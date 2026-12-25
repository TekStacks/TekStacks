<?php

namespace App\Features;

/**
 * The core's own features, defined in code because each one needs enforcement code. A package registers its own keys in
 * FeatureRegistry; the core names none of them.
 */
enum Feature: string implements FeatureKey
{
    use FeatureKeyDefaults;

    case Documentation = 'documentation';
    case Files = 'files';
    case OwnStorage = 'own_storage';
    case ChangeLog = 'change_log';
    case Network = 'network';
    case Services = 'services';
    case Checklists = 'checklists';
    case Licenses = 'licenses';
    case LabelTemplates = 'label_templates';
    case PlatformFiles = 'platform_files';
    case Vault = 'vault';
    case OutsideSources = 'outside_sources';

    public function label(): string
    {
        return match ($this) {
            self::Documentation => 'Documentation library',
            self::Files => 'Files and snippets',
            self::OwnStorage => 'Connect your own storage',
            self::ChangeLog => 'Change management',
            self::Network => 'Network documentation',
            self::Services => 'Domains and certificates',
            self::Checklists => 'Checklists',
            self::Licenses => 'Software and licenses',
            self::LabelTemplates => 'Label templates',
            self::PlatformFiles => 'Uploads on TekStacks storage',
            self::Vault => 'Vault',
            self::OutsideSources => 'Outside sources',
        };
    }

    /** Shown beside the switch or number on the admin Plans page. */
    public function description(): string
    {
        return match ($this) {
            self::Documentation => 'Markdown pages per client with diagrams and full history: runbooks and how things are set up.',
            self::Files => 'Uploads and gist style snippets per client, with versions and public share links.',
            self::OwnStorage => 'Connecting an S3 compatible bucket (Amazon S3, Cloudflare R2, Backblaze B2, Wasabi) for new uploads.',
            self::ChangeLog => 'Changes made to a client\'s systems: why, who asked, who did it, what it touched and how to undo it.',
            self::Network => 'Racks, switch ports, VLANs, subnets and IP addresses per client, with each subnet\'s fill and next free addresses.',
            self::Services => 'Domains, SSL certificates, hosting and subscriptions per client: where each was bought, what it costs and when it expires.',
            self::Checklists => 'Computer setup, onboarding and offboarding checklists from the company\'s own templates.',
            self::Licenses => 'Software per client with license keys, seats given to employees or equipment, and renewal dates.',
            self::LabelTemplates => 'Label sizes and layouts for thermal printers, with Code 128 barcodes. Without it, everyone gets the standard 2.25 x 1.25 inch label.',
            self::PlatformFiles => 'Uploaded files can be kept on TekStacks storage. Off, uploads need the company\'s own storage; documentation attachments and snippets still use TekStacks storage.',
            self::Vault => 'Encrypted secrets on equipment, software, services and circuits (passwords, tokens, keys, certificates), and config backups of network equipment, behind their own permissions.',
            self::OutsideSources => 'Connecting outside tools that send incoming updates, each with its own saved credentials. Spreadsheet imports are on every plan.',
        };
    }

    /** One sentence for the pricing page, under the line or behind its info icon. */
    public function pricingHint(): ?string
    {
        return match ($this) {
            self::Documentation => 'Runbooks, how things are set up and diagrams, written in Markdown with every revision kept.',
            self::Files => 'Scripts, configs and exports, snippets you can share, and rack photos.',
            self::OwnStorage => 'Keep files in your own S3 compatible bucket, such as Amazon S3 or Cloudflare R2.',
            self::ChangeLog => 'Record why each change was made, and how to undo it.',
            self::Network => 'Racks, switch ports, cables, power, circuits, VLANs and IP addresses, and what holds each one.',
            self::Services => 'Track domains, certificates, hosting and subscriptions, and see what expires next.',
            self::Checklists => 'Computer setup, onboarding and offboarding, step by step, from templates you edit.',
            self::Licenses => 'Keys, seats and renewals for every product, and who or what has a seat.',
            self::LabelTemplates => 'Your own label sizes and layouts, with Code 128 barcodes, for Zebra and other thermal printers.',
            self::PlatformFiles => null,
            self::Vault => 'Encrypted passwords, keys and certificates on the equipment they belong to, and config backups.',
            self::OutsideSources => 'Bring records in from the other tools you use, reviewed before anything changes.',
        };
    }

    /** Whether a plan may sell it as an add-on: never the storage rule. */
    public function canBeAddOn(): bool
    {
        return $this !== self::PlatformFiles;
    }

    /**
     * Whether pricing, Billing and the marketing feature list name it. PlatformFiles is a storage rule, said in words
     * where it matters.
     */
    public function isListed(): bool
    {
        return $this !== self::PlatformFiles;
    }

    /** The core's features are all on or off; the limits are the billing package's. */
    public function isLimit(): bool
    {
        return false;
    }

    public function module(): string
    {
        return match ($this) {
            self::Documentation => 'docs',
            self::Files, self::OwnStorage, self::PlatformFiles => 'files',
            self::ChangeLog => 'changes',
            self::Network => 'network',
            self::Services => 'services',
            self::Checklists => 'checklists',
            self::Licenses => 'licenses',
            self::Vault => 'vault',
            default => 'core',
        };
    }
}
