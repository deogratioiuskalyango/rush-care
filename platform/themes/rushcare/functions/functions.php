<?php

use Botble\Menu\Facades\Menu;
use Botble\Media\Facades\RvMedia;
use Botble\Theme\Supports\ThemeSupport;

register_page_template([
    'default' => __('Default'),
    'full-width' => __('Full width'),
]);

register_sidebar([
    'id' => 'footer_sidebar',
    'name' => __('Footer sidebar'),
    'description' => __('Widgets in the footer'),
]);

Menu::addMenuLocation('main-menu', __('Main navigation'));
Menu::addMenuLocation('footer-menu', __('Footer links'));

RvMedia::setUploadPathAndURLToPublic();
RvMedia::addSize('product-thumb', 400, 400)
    ->addSize('medium', 600, 600)
    ->addSize('small', 150, 150);

ThemeSupport::registerSiteLogoHeight();

if (! function_exists('rc_store')) {
    /**
     * A store detail from Theme options → Store details. Empty values are
     * returned as '' so templates can hide the line instead of showing a
     * made-up phone number or licence.
     */
    function rc_store(string $key, ?string $default = null): string
    {
        $defaults = [
            'name' => 'Rush Care Pharmacy',
            'delivery_promise' => 'Medicines delivered to your door',
            'delivery_area' => 'Kampala and Wakiso',
            'free_delivery_from' => '',
            'phone' => '',
            'whatsapp' => '',
            'email' => '',
            'address' => '',
            'licence' => '',
            'pharmacist' => '',
            'psu_reg' => '',
            'hours' => '',
        ];

        $value = theme_option('rc_' . $key, $default ?? ($defaults[$key] ?? ''));

        return is_string($value) ? trim($value) : '';
    }
}

if (! function_exists('rc_whatsapp_url')) {
    function rc_whatsapp_url(string $text = ''): string
    {
        $number = preg_replace('/\D+/', '', rc_store('whatsapp'));

        if (! $number) {
            return '';
        }

        return 'https://wa.me/' . $number . ($text !== '' ? '?text=' . rawurlencode($text) : '');
    }
}

if (! function_exists('rc_requires_prescription')) {
    /**
     * A product needs a prescription when it carries the "Prescription required"
     * product tag (matched by name). The tag is set by the pharmacist in the admin, never guessed here.
     */
    function rc_requires_prescription($product): bool
    {
        if (! $product || ! method_exists($product, 'tags')) {
            return false;
        }

        $tags = $product->relationLoaded('tags') ? $product->tags : $product->tags()->get();

        return $tags->contains(fn ($tag) => \Illuminate\Support\Str::slug((string) $tag->name) === 'prescription-required');
    }
}

require_once __DIR__ . '/theme-options.php';

if (! function_exists('rc_category_icon')) {
    /** Icon for a category from words in its name (home tiles and the menu), so no image is needed. */
    function rc_category_icon(string $name): string
    {
        $n = mb_strtolower($name);
        foreach ([
            'sexual' => 'heart', 'baby' => 'baby', 'mother' => 'baby', 'mum' => 'baby',
            'vitamin' => 'leaf', 'supplement' => 'leaf', 'nutrition' => 'leaf', 'wellness' => 'leaf', 'herbal' => 'leaf',
            'device' => 'device', 'monitor' => 'device', 'equipment' => 'device', 'test' => 'device',
            'skin' => 'drop', 'beauty' => 'drop', 'personal' => 'bottle', 'hygiene' => 'bottle',
            'first aid' => 'shield', 'sexual' => 'heart', 'heart' => 'heart', 'diabet' => 'stethoscope',
            'prescription' => 'rx',
        ] as $word => $icon) {
            if (str_contains($n, $word)) {
                return $icon;
            }
        }

        return 'pill';
    }
}


if (! function_exists('rc_setup_hint')) {
    /**
     * Setup instructions ("go to Admin → …") are for staff only. Signed-in admins see
     * the instruction; customers see a plain sentence about what to do instead.
     */
    function rc_setup_hint(string $forAdmin, string $forCustomer): string
    {
        return auth()->guard('web')->check() ? $forAdmin : $forCustomer;
    }
}
