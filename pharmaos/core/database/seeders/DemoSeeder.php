<?php

namespace Database\Seeders;

use App\Models\DemandSource;
use App\Models\Document;
use App\Models\Membership;
use App\Models\MembershipRole;
use App\Models\Organisation;
use App\Models\Product;
use App\Models\ProductMapping;
use App\Models\User;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Local demo data for looking at the web app: one demo organisation, a planner, two made-up products,
 * one consented shop source and 30 weeks of invented weekly sales. Every row is is_demo and every name says "Demo"
 * or "Test substance", so nothing reads as a real product or clinical claim.
 *
 *   php artisan db:seed --class=DemoSeeder --database=pgsql_owner
 *
 * Sign-in: planner@demo.test, password from PHARMAOS_DEMO_PASSWORD (set it in your local .env).
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('DemoSeeder only runs in local or testing.');
        }
        $password = (string) config('services.demo.password');
        if (strlen($password) < 12) {
            throw new RuntimeException('Set PHARMAOS_DEMO_PASSWORD (12+ characters) in your local .env first.');
        }

        TenantContext::system(fn (string $c) => DB::connection($c)->transaction(function () use ($c, $password) {
            if (Organisation::on($c)->where('name', 'Demo Pharma Ltd')->exists()) {
                $this->command?->info('Demo data already there.');

                return;
            }

            $org = Organisation::on($c)->create(['name' => 'Demo Pharma Ltd', 'type' => 'self', 'country' => 'UG', 'is_demo' => true]);
            $user = User::on($c)->create(['name' => 'Demo Planner', 'email' => 'planner@demo.test', 'password' => $password]);
            $m = Membership::on($c)->create(['org_id' => $org->id, 'user_id' => $user->id, 'status' => 'active']);
            foreach (['planner', 'responsible_pharmacist'] as $role) {
                MembershipRole::on($c)->create(['org_id' => $org->id, 'membership_id' => $m->id, 'role' => $role]);
            }

            $consent = Document::on($c)->create(['org_id' => $org->id, 'number' => 'DSA-DEMO-001',
                'title' => 'Demo data-sharing agreement', 'type' => 'policy', 'owner_id' => $user->id]);
            Document::on($c)->create(['org_id' => $org->id, 'number' => 'SOP-DEMO-001',
                'title' => 'Demo weekly demand review', 'type' => 'SOP', 'owner_id' => $user->id]);

            $products = [];
            foreach ([['DEMO-A', 'Test substance A', '500 mg', 120], ['DEMO-B', 'Test substance B', '250 mg/5 ml', 40]] as [$code, $name, $strength, $base]) {
                $products[$code] = [Product::on($c)->create(['org_id' => $org->id, 'code' => $code, 'generic_name' => $name,
                    'dosage_form' => str_contains($strength, 'ml') ? 'suspension' : 'tablet', 'strength_text' => $strength,
                    'route' => 'oral', 'is_demo' => true]), $base];
            }

            $source = DemandSource::on($c)->create(['org_id' => $org->id, 'name' => 'Demo shop, Kampala', 'kind' => 'rushcare_shop',
                'region' => 'Kampala', 'consent_document_id' => $consent->id, 'is_demo' => true]);

            $start = CarbonImmutable::now('Africa/Kampala')->startOfWeek()->subWeeks(30);
            foreach ($products as $code => [$product, $base]) {
                ProductMapping::on($c)->create(['org_id' => $org->id, 'source_id' => $source->id, 'external_code' => "SHOP-{$code}",
                    'product_id' => $product->id, 'confirmed_by' => $user->id]);
                for ($w = 0; $w < 30; $w++) {
                    $week = $start->addWeeks($w);
                    // Invented: gentle upward trend, a 4-week wobble, fixed pseudo-noise.
                    $qty = (int) round($base * (1 + $w * 0.01) + $base * 0.15 * sin($w * M_PI / 2) + (($w * 37) % 11) - 5);
                    DB::connection($c)->table('demand_observations')->insert(['id' => (string) Str::uuid7(), 'org_id' => $org->id,
                        'source_id' => $source->id, 'external_code' => "SHOP-{$code}", 'external_name' => "Demo shop name for {$code}",
                        'period_start' => $week->toDateString(), 'period_end' => $week->addDays(6)->toDateString(),
                        'qty_sold' => max(0, $qty), 'uom' => 'unit', 'is_demo' => true, 'received_at' => now()]);
                }
            }
            // One code the shop sends that nobody has matched yet, so the Demand screen shows that list.
            DB::connection($c)->table('demand_observations')->insert(['id' => (string) Str::uuid7(), 'org_id' => $org->id,
                'source_id' => $source->id, 'external_code' => 'SHOP-UNKNOWN-7', 'external_name' => 'Demo unmatched item',
                'period_start' => $start->toDateString(), 'period_end' => $start->addDays(6)->toDateString(),
                'qty_sold' => 12, 'uom' => 'unit', 'is_demo' => true, 'received_at' => now()]);

            $this->command?->info('Demo organisation ready. Sign in as planner@demo.test with PHARMAOS_DEMO_PASSWORD.');
        }));
    }
}
