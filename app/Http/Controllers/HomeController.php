<?php

namespace App\Http\Controllers;

use App\Support\Extensions\GuestHome;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The address of the instance ("/"): members go to the dashboard, guests to the start page of a
 * module (App\Support\Extensions\GuestHome) or, without one, to the login.
 */
class HomeController extends Controller
{
    public function __invoke(Request $request, GuestHome $home): Response
    {
        if ($request->user()) {
            return to_route('dashboard');
        }

        $controller = $home->controller();

        return $controller !== null ? app()->call([app($controller), '__invoke']) : to_route('login');
    }
}
