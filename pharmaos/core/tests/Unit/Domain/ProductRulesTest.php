<?php

namespace Tests\Unit\Domain;

use App\Domain\Products\ClinicalReview;
use App\Domain\Products\Gtin;
use App\Domain\Products\Registration;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class ProductRulesTest extends TestCase
{
    public function test_clinical_changes_need_a_new_review_but_names_and_codes_do_not(): void
    {
        $this->assertTrue(ClinicalReview::requiresReReview('products', ['strength_text']));
        $this->assertTrue(ClinicalReview::requiresReReview('products', ['brand_name', 'components']));
        $this->assertFalse(ClinicalReview::requiresReReview('products', ['brand_name', 'code']));
        $this->assertTrue(ClinicalReview::requiresReReview('substances', ['inn_name']));
    }

    public function test_only_granted_unexpired_registrations_allow_sale(): void
    {
        $today = new DateTimeImmutable('2026-12-14');
        $this->assertTrue(Registration::isSellable('granted', null, $today));
        $this->assertTrue(Registration::isSellable('granted', new DateTimeImmutable('2026-12-14'), $today));
        $this->assertFalse(Registration::isSellable('granted', new DateTimeImmutable('2026-12-13'), $today));
        $this->assertFalse(Registration::isSellable('submitted', null, $today));
    }

    public function test_authority_must_match_country(): void
    {
        $this->assertTrue(Registration::authorityMatchesCountry('NDA', 'ug'));
        $this->assertFalse(Registration::authorityMatchesCountry('PPB', 'UG'));
        $this->assertFalse(Registration::authorityMatchesCountry('FDA', 'US'));
    }

    public function test_gtin_check_digits(): void
    {
        $this->assertTrue(Gtin::isValid('4006381333931'));   // GTIN-13 example
        $this->assertTrue(Gtin::isValid('036000291452'));    // UPC-A
        $this->assertTrue(Gtin::isValid('96385074'));        // GTIN-8
        $this->assertFalse(Gtin::isValid('4006381333932'));
        $this->assertFalse(Gtin::isValid('12345'));
        $this->assertFalse(Gtin::isValid('400638133393A'));
    }
}
