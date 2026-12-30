<?php

namespace Botble\RushCare\Http\Middleware;

use Botble\RushCare\Models\SearchSynonym;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Website search: a brand name a pharmacist has mapped (Panadol → paracetamol) is searched as the
 * generic name, and the page says so. Only reviewed rows count. The ecommerce plugin is untouched.
 */
class SearchSynonyms
{
    private const ROUTES = ['public.products', 'public.rushcare.ajax-search'];

    public function handle(Request $request, Closure $next): Response
    {
        $q = $request->query('q');
        if (is_string($q) && trim($q) !== '' && mb_strlen($q) <= 80 && in_array($request->route()?->getName(), self::ROUTES, true)) {
            $generic = SearchSynonym::query()->whereNotNull('reviewed_at')->where('term', mb_strtolower(trim($q)))->value('generic');
            if (is_string($generic) && $generic !== '') {
                $request->query->set('q', $generic);
                $request->merge(['q' => $generic]);
                $request->attributes->set('rc_searched_for', trim($q)); // read by the theme's search view
            }
        }

        return $next($request);
    }
}
