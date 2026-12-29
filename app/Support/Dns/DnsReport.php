<?php

namespace App\Support\Dns;

/** A full DNS report for one domain, run live: the verdicts, the raw answers of every nameserver, and what did not answer. */
class DnsReport
{
    public function __construct(private readonly DnsSurvey $survey, private readonly DnsChecks $checks) {}

    /**
     * @return array{domain: string, checked_at: string, tally: array{pass: int, warn: int, fail: int}, sections: list<array<string, mixed>>, raw: list<array<string, mixed>>, failed: list<string>}
     */
    public function build(string $domain): array
    {
        $facts = $this->survey->survey($domain);
        $sections = $this->checks->sections($facts);

        return [
            'domain' => $domain,
            'checked_at' => now()->utc()->toIso8601String(),
            'tally' => $this->checks->tally($sections),
            'sections' => $sections,
            'raw' => array_values(array_map(fn (array $nameserver) => $this->raw($domain, $nameserver), $facts['nameservers'])),
            'failed' => $this->failed($facts),
        ];
    }

    /**
     * Rules a saved report meets, so it is drawn the same as a fresh one. Unknown keys are left out of what passes.
     *
     * @return array<string, string>
     */
    public static function savedRules(string $prefix): array
    {
        $rules = [
            '' => 'required|array', 'domain' => 'required|string', 'checked_at' => 'required|date',
            'tally' => 'required|array', 'tally.pass' => 'required|integer', 'tally.warn' => 'required|integer', 'tally.fail' => 'required|integer',
            'sections' => 'present|array', 'sections.*.key' => 'present|nullable|string', 'sections.*.title' => 'required|string', 'sections.*.checks' => 'present|array',
            'sections.*.checks.*.status' => 'required|in:pass,warn,fail,info', 'sections.*.checks.*.title' => 'required|string',
            'sections.*.checks.*.detail' => 'present|string', 'sections.*.checks.*.values' => 'present|array', 'sections.*.checks.*.values.*' => 'string',
            'raw' => 'present|array', 'raw.*.host' => 'required|string', 'raw.*.ip' => 'present|nullable|string', 'raw.*.note' => 'present|nullable|string',
            'raw.*.answers' => 'present|array', 'raw.*.answers.*.question' => 'required|string', 'raw.*.answers.*.outcome' => 'present|nullable|string',
            'raw.*.answers.*.records' => 'present|array', 'raw.*.answers.*.records.*.name' => 'present|string', 'raw.*.answers.*.records.*.type' => 'required|string',
            'raw.*.answers.*.records.*.ttl' => 'present|integer', 'raw.*.answers.*.records.*.value' => 'present|string', 'raw.*.answers.*.records.*.data' => 'array',
        ];

        return array_combine(array_map(fn (string $key) => $key === '' ? $prefix : "{$prefix}.{$key}", array_keys($rules)), $rules);
    }

    /**
     * Every question that got no answer, with where it was asked and the client's own reason, for the log.
     *
     * @param  array<string, mixed>  $facts
     * @return list<string>
     */
    private function failed(array $facts): array
    {
        return array_map(fn (array $miss) => "{$miss['question']} at {$miss['server']}: {$miss['cause']}", $facts['unanswered']);
    }

    /**
     * What one nameserver answered to each question, in the order asked.
     *
     * @param  array<string, mixed>  $nameserver
     * @return array{host: string, ip: string|null, note: string|null, answers: list<array{question: string, outcome: string|null, records: list<array<string, mixed>>}>}
     */
    private function raw(string $domain, array $nameserver): array
    {
        $note = match (true) {
            $nameserver['ip'] === null => 'Not asked: no address.',
            $nameserver['refused'] => 'Not asked: '.NetDns2Probe::REFUSED.'.',
            default => null,
        };

        $answers = [];
        foreach ($nameserver['answers'] as $key => $answer) {
            [$prefix, $type] = DnsSurvey::QUESTIONS[$key];
            $answers[] = [
                'question' => "{$type} {$prefix}{$domain}",
                'outcome' => match (true) {
                    $answer['rcode'] === null => 'No answer: '.$answer['error'],
                    $answer['rcode'] !== 'NOERROR' => $answer['rcode'],
                    $answer['answer'] === [] => 'No records',
                    default => null,
                },
                'records' => $answer['answer'],
            ];
        }

        return ['host' => $nameserver['host'], 'ip' => $nameserver['ip'], 'note' => $note, 'answers' => $answers];
    }
}
