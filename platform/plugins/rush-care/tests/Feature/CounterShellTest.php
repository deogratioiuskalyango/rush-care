<?php

namespace Botble\RushCare\Tests\Feature;

/** The PWA shell: offline page, service worker and manifest load without a session. */
class CounterShellTest extends FeatureTestCase
{
    public function test_offline_page_and_service_worker_need_no_session(): void
    {
        $this->get(route('rush-care.counter.offline'))->assertOk()->assertSee('No network')->assertSee('Go to Sell');

        $sw = $this->get(route('rush-care.counter.sw'))->assertOk();
        $this->assertStringContainsString('offline', (string) $sw->getContent());

        $this->get(route('rush-care.counter.manifest'))->assertOk()
            ->assertJsonPath('display', 'standalone')->assertJsonPath('theme_color', '#1B4FD8');
    }

    public function test_counter_pages_still_need_sign_in(): void
    {
        $this->get(route('rush-care.counter.sell'))->assertRedirect();
        $this->get(route('rush-care.counter.sales'))->assertRedirect();
    }
}
