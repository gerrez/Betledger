<?php

namespace App\Http\Middleware;

use App\Domain\Navigation\RememberedFilters;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Opening a page that remembers its state (see RememberedFilters) without URL parameters,
 * from the menu say, leads to the page with the state it was last left in. A URL with
 * parameters is shown as it is, and the page remembers it in turn.
 */
class RestoreRememberedFilters
{
    public function __construct(private readonly RememberedFilters $remembered) {}

    public function handle(Request $request, Closure $next, string $page): Response
    {
        $user = $request->user();

        if ($request->isMethod('GET') && $request->query() === [] && $user instanceof User) {
            $query = $this->remembered->recall($user, $page);

            if ($query !== []) {
                // Keep what the previous page flashed (the feedback banner) for the page redirected to.
                $request->session()->reflash();

                return redirect()->to($request->url().'?'.http_build_query($query));
            }
        }

        return $next($request);
    }
}
