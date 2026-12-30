<?php

use Botble\Shortcode\View\View;
use Botble\Theme\Theme;

return [

    'inherit' => null,

    'events' => [

        'before' => function ($theme): void {
        },

        'beforeRenderTheme' => function (Theme $theme): void {
            $version = get_cms_version() . '.1';

            // The whole site is a shop, so Bootstrap and the ecommerce styles load on
            // every page (product grid, cart, checkout, customer area all use them).
            foreach ([
                'bootstrap' => 'vendor/core/plugins/ecommerce/libraries/bootstrap/bootstrap.min.css',
                'ecommerce-front' => 'vendor/core/plugins/ecommerce/css/front-ecommerce.css',
                'ecommerce' => 'vendor/core/plugins/ecommerce/css/ecommerce.css',
                'ecommerce-customer' => 'vendor/core/plugins/ecommerce/css/customer.css',
                'ecommerce-swatch' => 'vendor/core/plugins/ecommerce/css/front-product-swatch.css',
            ] as $name => $path) {
                $theme->asset()->add($name, asset($path), [], [], $version);
            }

            // Pass the cache-buster as the version argument, never in the URL:
            // add() detects style vs script by the file extension.
            $theme->asset()->usePath()->add('rushcare', 'css/rushcare.css', ['bootstrap'], [], $version);

            $theme->asset()->container('footer')
                ->add('jquery', asset('vendor/core/core/base/libraries/jquery.min.js'), [], [], $version)
                // jQuery 4 removed $.type, $.isArray etc.; slick (product gallery) still calls them.
                ->add('jquery-compat', asset('vendor/core/core/base/libraries/jquery-compat/jquery4-compat.js'), ['jquery'], [], $version)
                ->add('bootstrap-js', asset('vendor/core/plugins/ecommerce/libraries/bootstrap/bootstrap.min.js'), ['jquery'], [], $version)
                ->add('front-ecommerce-js', asset('vendor/core/plugins/ecommerce/js/front-ecommerce.js'), ['jquery'], [], $version); // same handle as EcommerceHelper::registerThemeAssets(), so it loads once

            $theme->asset()->container('footer')->usePath()->add('rushcare-js', 'js/rushcare.js', ['jquery'], [], $version);

            if (function_exists('shortcode')) {
                $theme->composer(['page', 'post'], function (View $view): void {
                    $view->withShortcodes();
                });
            }
        },

        'beforeRenderLayout' => [
            'default' => function ($theme): void {
            },
        ],
    ],
];
