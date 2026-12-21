<?php

namespace App\Auth\Oidc;

use Illuminate\Container\Attributes\Singleton;

/** @api */
#[Singleton]
final class VerifiedEmailClaims
{
    /** Microsoft Entra ID's issuer URLs start with this; the trailing slash keeps lookalike hosts out. */
    public const ENTRA_ISSUER = 'https://login.microsoftonline.com/';

    private const STANDARD = 'email_verified';

    /**
     * Entra's xms_edov says the directory verified the email's domain.
     *
     * @var list<array{prefix: string, claim: string}>
     */
    private array $added = [['prefix' => self::ENTRA_ISSUER, 'claim' => 'xms_edov']];

    /**
     * A claim that confirms the email, beside email_verified, for issuers whose URL starts with the prefix. End the
     * prefix with a slash so a lookalike host cannot match it.
     */
    public function add(string $issuerPrefix, string $claim): self
    {
        $this->added[] = ['prefix' => $issuerPrefix, 'claim' => $claim];

        return $this;
    }

    /** @return list<string> */
    public function for(string $issuer): array
    {
        $claims = [self::STANDARD];
        foreach ($this->added as $added) {
            if (str_starts_with($issuer, $added['prefix'])) {
                $claims[] = $added['claim'];
            }
        }

        return array_values(array_unique($claims));
    }
}
