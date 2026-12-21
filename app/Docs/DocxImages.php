<?php

namespace App\Docs;

use App\Models\DocAttachment;
use finfo;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Validation\ValidationException;
use LogicException;
use Throwable;
use XMLReader;
use ZipArchive;

/**
 * The images in a Word document's body, in reading order: each DrawingML `a:blip` and VML `v:imagedata` in `w:body`,
 * tables included, is the next number. Inside `mc:AlternateContent` only `mc:Choice` is read, so a picture saved twice
 * counts once. Headers, footers, comments and notes are separate parts and are never read. A picture Word reuses counts
 * at each place, and a linked picture keeps its number with no part.
 *
 * The document comes from a chat, so it is read as hostile: the entry count, the image count, each part's declared size
 * and the total bytes copied out are capped, parts are read through streams with a running byte count (never
 * extractTo), and the XML is read with XMLReader with no network, no entity substitution and no DTD; a document type
 * declaration or an entity reference is refused. Pure reading over a local file: no database. Images are copied on
 * demand into $tempDir, which close() deletes.
 */
final class DocxImages
{
    public const MAX_ENTRIES = 10000;

    public const MAX_DOCUMENT_BYTES = 100 * 1024 * 1024;

    /**
     * Bytes copied out of one document in all, counted as they are read: deflate turns 10 MB of zeros into 10 KB, so
     * without it a 50 MB upload naming thousands of such images could fill the server's disk.
     */
    public const MAX_EXTRACTED_BYTES = 200 * 1024 * 1024;

    public const TOO_LARGE_TOGETHER = 'The images in that document are too large to read together.';

    /** Image references read from one body: one picture reused a million times must not exhaust memory. */
    public const MAX_IMAGES = 5000;

    public const REFUSED = 'Upload the Word document (.docx) your assistant read.';

    /** The main document type of a .docx, as [Content_Types].xml names it. */
    public const MAIN_TYPE = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml';

    /** Content types and relationships are small; anything larger is not a document Word wrote. */
    private const MAX_PACKAGE_PART_BYTES = 10 * 1024 * 1024;

    /** Characters of body text kept on each side of an image. */
    private const CONTEXT = 80;

    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private const R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const A = 'http://schemas.openxmlformats.org/drawingml/2006/main';

    private const V = 'urn:schemas-microsoft-com:vml';

    private const MC = 'http://schemas.openxmlformats.org/markup-compatibility/2006';

    private const PR = 'http://schemas.openxmlformats.org/package/2006/relationships';

    /** @var list<array{n: int, part: ?string, context: string}> */
    private array $images = [];

    private bool $closed = false;

    /** Bytes copied out so far, including any later discarded. */
    private int $extracted = 0;

    /** Text read so far, whitespace collapsed, only its end kept. */
    private string $tail = '';

    /** @var array<int, string> text after each image, by the image's index */
    private array $after = [];

    /** @var array<int, true> images whose text after is still short of CONTEXT */
    private array $pending = [];

    /** @var list<array{rel: ?string, before: string}> */
    private array $found = [];

    private function __construct(private readonly ZipArchive $zip, private readonly string $tempDir, private readonly int $maxExtractedBytes) {}

    /** Opens and numbers the document, or refuses it on `file`. */
    public static function open(string $path, string $tempDir, int $maxDocumentBytes = self::MAX_DOCUMENT_BYTES, int $maxExtractedBytes = self::MAX_EXTRACTED_BYTES): self
    {
        $zip = new ZipArchive;
        if (! is_file($path) || $zip->open($path, ZipArchive::RDONLY) !== true) {
            throw self::refuse();
        }

        $reader = new self($zip, $tempDir, $maxExtractedBytes);
        try {
            if ($zip->count() > self::MAX_ENTRIES) {
                throw self::refuse('That document has too many parts to read.');
            }
            $stat = $zip->statName('word/document.xml');
            if ($stat === false || ! self::isWordDocument($zip)) {
                throw self::refuse();
            }
            if ($stat['size'] > $maxDocumentBytes) {
                throw self::refuse('That document is too large to read.');
            }
            $reader->number($maxDocumentBytes);
        } catch (Throwable $e) {
            $reader->close();
            throw $e;
        }

        return $reader;
    }

    /**
     * @return list<array{n: int, part: ?string, context: string}> the body's images in reading order; part null for a
     *                                                             linked or missing one
     */
    public function images(): array
    {
        return $this->images;
    }

    /** A part's uncompressed size as the zip declares it, which may lie; extract() counts the real bytes. */
    public function declaredSize(string $part): int
    {
        $stat = $this->zip->statName($part);
        if ($stat === false) {
            throw new LogicException("No part {$part} in the document.");
        }

        return (int) $stat['size'];
    }

    /** Whether $bytes more would pass the cap on what one document may have copied out. */
    public function wouldPassCap(int $bytes): bool
    {
        return $this->extracted + $bytes > $this->maxExtractedBytes;
    }

    /**
     * Copies an image part into the temporary directory and sniffs its type. Null when it is larger than $maxBytes (an
     * attachment's limit unless given), by its declared size or by the bytes actually read. Refused on `file` once the
     * bytes copied out of this document would pass MAX_EXTRACTED_BYTES, checked against the declared size first and the
     * bytes read as they come.
     *
     * @return array{path: string, mime: string, size: int}|null
     */
    public function extract(string $part, ?int $maxBytes = null): ?array
    {
        $each = $maxBytes ?? DocAttachment::MAX_KB * 1024;
        $declared = $this->declaredSize($part);
        if ($declared > $each) {
            return null;
        }
        if ($this->wouldPassCap($declared)) {
            throw self::refuse(self::TOO_LARGE_TOGETHER);
        }

        $remaining = $this->maxExtractedBytes - $this->extracted;
        $path = $this->tempFile();
        $read = 0;
        $size = self::copy($this->zip, $part, $path, min($each, $remaining), $read);
        $this->extracted += $read;
        if ($size === null) {
            @unlink($path);
            if ($remaining < $each) {
                throw self::refuse(self::TOO_LARGE_TOGETHER);
            }

            return null;
        }

        return ['path' => $path, 'mime' => (string) (new finfo(FILEINFO_MIME_TYPE))->file($path), 'size' => $size];
    }

    /** Deletes an extracted image now rather than at close(), for one that will not be stored. */
    public function discard(string $path): void
    {
        if (str_starts_with($path, $this->tempDir.'/')) {
            @unlink($path);
        }
    }

    /** Closes the document and deletes everything copied out of it. */
    public function close(): void
    {
        if (! $this->closed) {
            $this->closed = true;
            $this->zip->close();
        }
        (new Filesystem)->deleteDirectory($this->tempDir);
    }

    public function __destruct()
    {
        $this->close();
    }

    private static function isWordDocument(ZipArchive $zip): bool
    {
        $types = self::readSmall($zip, '[Content_Types].xml');
        if ($types === null) {
            return false;
        }
        $xml = self::xml($types);
        while (self::next($xml)) {
            if ($xml->nodeType === XMLReader::ELEMENT && $xml->localName === 'Override'
                && strtolower((string) $xml->getAttribute('PartName')) === '/word/document.xml') {
                return $xml->getAttribute('ContentType') === self::MAIN_TYPE;
            }
        }

        return false;
    }

    /** Walks w:body in document order, numbering each image and keeping the text around it. */
    private function number(int $maxDocumentBytes): void
    {
        $rels = $this->relationships();
        $document = $this->tempFile();
        if (self::copy($this->zip, 'word/document.xml', $document, $maxDocumentBytes) === null) {
            throw self::refuse('That document is too large to read.');
        }

        $xml = new XMLReader;
        $previous = libxml_use_internal_errors(true);
        try {
            if (! $xml->open($document, null, LIBXML_NONET)) {
                throw self::refuse();
            }
            $inBody = false;
            $skip = false;
            while (self::next($xml, $skip)) {
                $skip = false;
                if ($xml->nodeType === XMLReader::END_ELEMENT && $xml->namespaceURI === self::W) {
                    match ($xml->localName) {
                        'p' => $this->text(' '),
                        'body' => $inBody = false,
                        default => null,
                    };

                    continue;
                }
                if ($xml->nodeType !== XMLReader::ELEMENT) {
                    continue;
                }
                if ($xml->namespaceURI === self::W && $xml->localName === 'body') {
                    $inBody = ! $xml->isEmptyElement;

                    continue;
                }
                if (! $inBody) {
                    continue;
                }

                match (true) {
                    // The VML copy Word keeps for old readers is the same picture again.
                    $xml->namespaceURI === self::MC && $xml->localName === 'Fallback' => $skip = true,
                    $xml->namespaceURI === self::A && $xml->localName === 'blip' => $this->image($xml->getAttributeNs('embed', self::R), $xml->getAttributeNs('link', self::R) !== null),
                    $xml->namespaceURI === self::V && $xml->localName === 'imagedata' => $this->image($xml->getAttributeNs('id', self::R), false),
                    $xml->namespaceURI === self::W && $xml->localName === 't' => $this->text($xml->readString()),
                    $xml->namespaceURI === self::W && in_array($xml->localName, ['tab', 'br', 'cr'], true) => $this->text(' '),
                    default => null,
                };
            }
            if (libxml_get_errors() !== []) {
                throw self::refuse();
            }
        } finally {
            $xml->close();
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            @unlink($document);
        }

        foreach ($this->found as $i => $image) {
            $target = $image['rel'] === null ? null : ($rels[$image['rel']] ?? null);
            $context = trim(implode(' ', array_filter([trim($image['before']), '[image]', trim(mb_substr($this->after[$i] ?? '', 0, self::CONTEXT))])));
            $this->images[] = ['n' => $i + 1, 'part' => $target, 'context' => $context];
        }
    }

    /** $rel is null for a linked picture, which still takes its number. */
    private function image(?string $rel, bool $linked): void
    {
        if ($rel === null && ! $linked) {
            return;
        }
        if (count($this->found) >= self::MAX_IMAGES) {
            throw self::refuse('That document has more images than TekStacks reads ('.self::MAX_IMAGES.').');
        }
        $this->found[] = ['rel' => $rel, 'before' => mb_substr($this->tail, -self::CONTEXT)];
        $this->after[count($this->found) - 1] = '';
        $this->pending[count($this->found) - 1] = true;
    }

    private function text(string $text): void
    {
        $text = (string) preg_replace('/\s+/u', ' ', $text);
        if ($this->tail === '' || str_ends_with($this->tail, ' ')) {
            $text = ltrim($text, ' ');
        }
        if ($text === '') {
            return;
        }

        foreach (array_keys($this->pending) as $i) {
            // Only the start of a long run of text can be context, so a huge one is not copied for every image.
            $this->after[$i] .= mb_strcut($text, 0, self::CONTEXT * 4);
            if (mb_strlen($this->after[$i]) >= self::CONTEXT) {
                unset($this->pending[$i]);
            }
        }

        $this->tail .= $text;
        if (strlen($this->tail) > 4096) {
            $this->tail = mb_strcut($this->tail, strlen($this->tail) - 2048);
        }
    }

    /** @return array<string, ?string> relationship id => the part it names, null for an external or missing one */
    private function relationships(): array
    {
        $rels = self::readSmall($this->zip, 'word/_rels/document.xml.rels');
        if ($rels === null) {
            return [];
        }

        $found = [];
        $xml = self::xml($rels);
        while (self::next($xml)) {
            if ($xml->nodeType !== XMLReader::ELEMENT || $xml->localName !== 'Relationship' || $xml->namespaceURI !== self::PR) {
                continue;
            }
            $id = (string) $xml->getAttribute('Id');
            $target = (string) $xml->getAttribute('Target');
            $part = strcasecmp((string) $xml->getAttribute('TargetMode'), 'External') === 0 ? null : self::resolve($target);
            $found[$id] = $part !== null && $this->zip->statName($part) !== false ? $part : null;
        }

        return $found;
    }

    /** A target relative to word/ (or absolute in the package) as a part name; null when it leaves the package. */
    private static function resolve(string $target): ?string
    {
        $path = str_starts_with($target, '/') ? ltrim($target, '/') : 'word/'.$target;
        $parts = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '..') {
                if (array_pop($parts) === null) {
                    return null;
                }
            } elseif ($segment !== '.' && $segment !== '') {
                $parts[] = $segment;
            }
        }

        return $parts === [] ? null : implode('/', $parts);
    }

    /** Reads one node, refusing a document type declaration or an entity reference wherever it appears. */
    private static function next(XMLReader $xml, bool $skipSubtree = false): bool
    {
        $read = $skipSubtree ? $xml->next() : $xml->read();
        if ($read && in_array($xml->nodeType, [XMLReader::DOC_TYPE, XMLReader::ENTITY_REF, XMLReader::ENTITY], true)) {
            throw self::refuse();
        }

        return $read;
    }

    private static function xml(string $source): XMLReader
    {
        $xml = XMLReader::XML($source, null, LIBXML_NONET);
        if (! $xml instanceof XMLReader) {
            throw self::refuse();
        }

        return $xml;
    }

    /** A package part of at most MAX_PACKAGE_PART_BYTES, or null when it is missing or larger. */
    private static function readSmall(ZipArchive $zip, string $part): ?string
    {
        $stat = $zip->statName($part);
        if ($stat === false || $stat['size'] > self::MAX_PACKAGE_PART_BYTES) {
            return null;
        }
        $stream = $zip->getStream($part);
        if ($stream === false) {
            return null;
        }
        $bytes = stream_get_contents($stream, self::MAX_PACKAGE_PART_BYTES + 1);
        fclose($stream);

        return is_string($bytes) && strlen($bytes) <= self::MAX_PACKAGE_PART_BYTES ? $bytes : null;
    }

    /** Streams a part to $path, stopping past $limit bytes (a declared size can lie). The bytes copied, or null. */
    private static function copy(ZipArchive $zip, string $part, string $path, int $limit, int &$read = 0): ?int
    {
        $in = $zip->getStream($part);
        if ($in === false) {
            throw self::refuse();
        }
        $out = fopen($path, 'wb');
        $size = 0;
        try {
            while (! feof($in)) {
                $chunk = fread($in, 65536);
                if ($chunk === false || $chunk === '') {
                    break;
                }
                $size += strlen($chunk);
                $read = $size;
                if ($size > $limit) {
                    return null;
                }
                fwrite($out, $chunk);
            }
        } finally {
            fclose($in);
            fclose($out);
        }

        return $size;
    }

    private function tempFile(): string
    {
        if (! is_dir($this->tempDir)) {
            mkdir($this->tempDir, 0700, true);
        }

        return $this->tempDir.'/'.bin2hex(random_bytes(12));
    }

    private static function refuse(string $message = self::REFUSED): ValidationException
    {
        return ValidationException::withMessages(['file' => $message]);
    }
}
