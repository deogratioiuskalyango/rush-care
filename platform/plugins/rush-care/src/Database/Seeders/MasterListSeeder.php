<?php

namespace Botble\RushCare\Database\Seeders;

use Botble\RushCare\Models\PackUnit;
use Botble\RushCare\Models\Product;
use Illuminate\Database\Seeder;

/**
 * Starter master list: common items Ugandan drug shops stock. Adds missing rows only.
 *
 * NEEDS PHARMACIST REVIEW: names, strengths, forms and pack sizes only. Every medicine is
 * UNCLASSIFIED (blocked in drug shops) until a pharmacist sets its NDA class and the
 * antimicrobial flag in Admin → Rush Care → Master list. No class is guessed here.
 * Sundries that are not medicines are NON_MEDICINE.
 */
class MasterListSeeder extends Seeder
{
    public const REVIEW = 'NEEDS PHARMACIST REVIEW';

    public function run(): void
    {
        foreach (self::items() as [$name, $generic, $strength, $form, $unit, $packs, $nonMedicine]) {
            $product = Product::query()->firstOrCreate(['name' => $name], [
                'generic_name' => $generic, 'strength' => $strength, 'form' => $form,
                'drug_class' => $nonMedicine ? 'NON_MEDICINE' : 'UNCLASSIFIED',
                'is_antimicrobial' => false, 'base_unit' => $unit, 'review_note' => self::REVIEW,
            ]);
            foreach ($packs as $pack => $units) {
                PackUnit::query()->firstOrCreate(['product_id' => $product->id, 'name' => $pack], ['base_units' => $units]);
            }
        }
    }

    /** @return list<array{0: string, 1: ?string, 2: ?string, 3: ?string, 4: string, 5: array<string, int>, 6: bool}> */
    public static function items(): array
    {
        $tab = ['strip' => 10, 'box' => 100];

        return [
            // [name, generic, strength, form, base unit, packs, non-medicine]
            ['Paracetamol 500 mg tablets', 'Paracetamol', '500 mg', 'tablet', 'tablet', $tab, false],
            ['Paracetamol 120 mg/5 ml syrup 100 ml', 'Paracetamol', '120 mg/5 ml', 'syrup', 'bottle', [], false],
            ['Ibuprofen 200 mg tablets', 'Ibuprofen', '200 mg', 'tablet', 'tablet', $tab, false],
            ['Ibuprofen 400 mg tablets', 'Ibuprofen', '400 mg', 'tablet', 'tablet', $tab, false],
            ['Ibuprofen 100 mg/5 ml suspension 100 ml', 'Ibuprofen', '100 mg/5 ml', 'suspension', 'bottle', [], false],
            ['Aspirin 300 mg tablets', 'Acetylsalicylic acid', '300 mg', 'tablet', 'tablet', $tab, false],
            ['Oral rehydration salts sachet', 'ORS', '20.5 g', 'powder', 'sachet', ['box' => 50], false],
            ['Zinc sulphate 20 mg dispersible tablets', 'Zinc sulphate', '20 mg', 'dispersible tablet', 'tablet', ['strip' => 10, 'box' => 100], false],
            ['ORS and zinc co-pack', 'ORS + zinc', null, 'co-pack', 'pack', [], false],
            ['Vitamin C 100 mg tablets', 'Ascorbic acid', '100 mg', 'tablet', 'tablet', $tab, false],
            ['Multivitamin tablets', 'Multivitamin', null, 'tablet', 'tablet', $tab, false],
            ['Multivitamin syrup 100 ml', 'Multivitamin', null, 'syrup', 'bottle', [], false],
            ['Ferrous sulphate 200 mg tablets', 'Ferrous sulphate', '200 mg', 'tablet', 'tablet', $tab, false],
            ['Folic acid 5 mg tablets', 'Folic acid', '5 mg', 'tablet', 'tablet', $tab, false],
            ['Ferrous + folic acid tablets', 'Ferrous sulphate + folic acid', null, 'tablet', 'tablet', $tab, false],
            ['Magnesium trisilicate tablets', 'Magnesium trisilicate', null, 'tablet', 'tablet', $tab, false],
            ['Antacid suspension 200 ml', 'Aluminium/magnesium hydroxide', null, 'suspension', 'bottle', [], false],
            ['Albendazole 400 mg tablets', 'Albendazole', '400 mg', 'tablet', 'tablet', ['box' => 100], false],
            ['Mebendazole 100 mg tablets', 'Mebendazole', '100 mg', 'tablet', 'tablet', ['strip' => 6, 'box' => 60], false],
            ['Chlorphenamine 4 mg tablets', 'Chlorphenamine', '4 mg', 'tablet', 'tablet', $tab, false],
            ['Cetirizine 10 mg tablets', 'Cetirizine', '10 mg', 'tablet', 'tablet', $tab, false],
            ['Loratadine 10 mg tablets', 'Loratadine', '10 mg', 'tablet', 'tablet', $tab, false],
            ['Cough syrup (simple linctus) 100 ml', 'Simple linctus', null, 'syrup', 'bottle', [], false],
            ['Hyoscine butylbromide 10 mg tablets', 'Hyoscine butylbromide', '10 mg', 'tablet', 'tablet', $tab, false],
            ['Loperamide 2 mg capsules', 'Loperamide', '2 mg', 'capsule', 'capsule', $tab, false],
            ['Bisacodyl 5 mg tablets', 'Bisacodyl', '5 mg', 'tablet', 'tablet', $tab, false],
            ['Glycerine suppositories', 'Glycerol', null, 'suppository', 'suppository', ['box' => 12], false],
            ['Calamine lotion 100 ml', 'Calamine', null, 'lotion', 'bottle', [], false],
            ['Gentian violet paint 25 ml', 'Gentian violet', null, 'paint', 'bottle', [], false],
            ['Hydrogen peroxide 6% 100 ml', 'Hydrogen peroxide', '6%', 'solution', 'bottle', [], false],
            ['Chlorhexidine antiseptic 100 ml', 'Chlorhexidine', null, 'solution', 'bottle', [], false],
            ['Povidone-iodine 10% solution 100 ml', 'Povidone-iodine', '10%', 'solution', 'bottle', [], false],
            ['Petroleum jelly 50 g', 'White soft paraffin', null, 'ointment', 'tub', [], false],
            ['Methyl salicylate ointment 30 g', 'Methyl salicylate', null, 'ointment', 'tube', [], false],
            ['Saline nasal drops 10 ml', 'Sodium chloride', '0.9%', 'nasal drops', 'bottle', [], false],
            ['Glucose powder 100 g', 'Glucose', null, 'powder', 'pack', [], false],
            // Sundries (not medicines)
            ['Cotton wool 100 g', null, null, null, 'roll', [], true],
            ['Crepe bandage 7.5 cm', null, null, null, 'roll', [], true],
            ['Gauze swabs 10 x 10 cm', null, null, null, 'piece', ['pack' => 100], true],
            ['Adhesive plaster roll', null, null, null, 'roll', [], true],
            ['Plasters (strips)', null, null, null, 'piece', ['box' => 100], true],
            ['Examination gloves', null, null, null, 'piece', ['box' => 100], true],
            ['Disposable face masks', null, null, null, 'piece', ['box' => 50], true],
            ['Digital thermometer', null, null, null, 'piece', [], true],
            ['Disposable syringe 5 ml', null, null, null, 'piece', ['box' => 100], true],
            ['Sanitary pads (pack of 8)', null, null, null, 'pack', [], true],
            ['Baby diapers (pack of 10)', null, null, null, 'pack', [], true],
            ['Hand sanitiser 100 ml', null, null, null, 'bottle', [], true],
            ['Toothpaste 100 g', null, null, null, 'tube', [], true],
            ['Mosquito repellent lotion 100 ml', null, null, null, 'bottle', [], true],
        ];
    }
}
