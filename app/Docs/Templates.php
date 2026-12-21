<?php

namespace App\Docs;

/**
 * Starting points for a new page. Each is ordinary Markdown with headings to fill in; nothing about a page remembers
 * which one it started from.
 */
class Templates
{
    /** Whether a body is empty or still exactly a starter, so switching starters loses nothing anyone wrote. */
    public static function untouched(?string $body): bool
    {
        $normal = fn (?string $text) => rtrim(str_replace("\r\n", "\n", (string) $text));

        return $normal($body) === '' || in_array($normal($body), array_map(fn (array $t) => $normal($t['body']), self::all()), true);
    }

    /** @return array<string, array{label: string, body: string}> */
    public static function all(): array
    {
        return [
            'firewall' => ['label' => 'Firewall', 'body' => <<<'MD'
## Summary
Make and model, firmware, where it is racked. Equipment: [[tag]]

## Interfaces
| Interface | Zone | Address | Notes |
|---|---|---|---|
| WAN | | | |
| LAN | | | |

## Rules worth knowing
-

## VPN
-

## How to get in
Admin URL, and which password manager entry holds the login.

## Changes
-
MD],
            'switch' => ['label' => 'Switch', 'body' => <<<'MD'
## Summary
Make and model, firmware, where it is racked. Equipment: [[tag]]

## VLANs
| VLAN | Name | Subnet | Notes |
|---|---|---|---|
| 1 | | | |

## Ports
| Port | Connects to | VLAN | Notes |
|---|---|---|---|
| 1 | | | |

## Uplinks
```mermaid
graph LR
  Switch --> Firewall
```
MD],
            'site' => ['label' => 'Location', 'body' => <<<'MD'
## Address and access
Address, hours, who has keys, alarm codes live in the password manager.

## Internet
| Provider | Circuit ID | Speed | Support phone |
|---|---|---|---|
| | | | |

## Network
```mermaid
graph LR
  ISP --> Firewall --> Switch
```

## Contacts
-
MD],
            'server' => ['label' => 'Server', 'body' => <<<'MD'
## Summary
What it does, operating system, where it runs. Equipment: [[tag]]

## Roles and services
-

## Backups
What is backed up, where to, how often, and the last time a restore was tested.

## Maintenance
Patch window, reboot notes.
MD],
            'procedure' => ['label' => 'Procedure', 'body' => <<<'MD'
## When to use this
-

## Steps
1.
2.
3.

## Checking it worked
-
MD],
        ];
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_map(fn (array $t) => $t['label'], self::all());
    }
}
