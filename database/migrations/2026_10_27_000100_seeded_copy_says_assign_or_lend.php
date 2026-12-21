<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Equipment is assigned or lent, never handed out. The Computer setup template's description changes only where it
 * still holds the seeded text, so whatever a company edited is kept.
 */
return new class extends Migration
{
    /** @var array{string, string} [seeded description, corrected description] of the Computer setup template */
    private const DESCRIPTION = ['Getting a new or reimaged computer ready to hand out.', 'Getting a new or reimaged computer ready to assign or lend.'];

    public function up(): void
    {
        $this->apply(0, 1);
    }

    public function down(): void
    {
        $this->apply(1, 0);
    }

    private function apply(int $from, int $to): void
    {
        DB::table('checklist_templates')->where('description', self::DESCRIPTION[$from])->update(['description' => self::DESCRIPTION[$to]]);
    }
};
