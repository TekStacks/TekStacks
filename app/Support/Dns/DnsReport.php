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
