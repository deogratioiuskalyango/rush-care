<?php

namespace Botble\RushCare\Database\Seeders;

use Botble\RushCare\Models\SearchSynonym;
use Illuminate\Database\Seeder;

/**
 * NEEDS PHARMACIST REVIEW: common brand names and the generic name to search for instead.
 * Seeded unchecked, so the website ignores them until a pharmacist ticks each one under
 * Rush Care → Search names. Existing rows are left alone.
 */
class SearchSynonymSeeder extends Seeder
{
    public const PAIRS = [
        'panadol' => 'paracetamol',
        'brufen' => 'ibuprofen',
        'flagyl' => 'metronidazole',
        'amoxil' => 'amoxicillin',
        'coartem' => 'artemether lumefantrine',
        'zyrtec' => 'cetirizine',
        'piriton' => 'chlorphenamine',
    ];

    public function run(): void
    {
        foreach (self::PAIRS as $term => $generic) {
            SearchSynonym::query()->firstOrCreate(['term' => $term], ['generic' => $generic]);
        }
    }
}
