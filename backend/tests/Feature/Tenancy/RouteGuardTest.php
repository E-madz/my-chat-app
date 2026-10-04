<?php

namespace Tests\Feature\Tenancy;

use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The tenant scope only protects a request if SetCurrentWorkspace ran. Forgetting the middleware on
 * a new route would silently turn the scope off for it, so this fails the build instead.
 */
class RouteGuardTest extends TestCase
{
    /** @return array<int, LaravelRoute> */
    private function operatorRoutes(): array
    {
        return array_values(array_filter(
            Route::getRoutes()->getRoutes(),
            fn (LaravelRoute $route) => str_starts_with($route->uri(), 'api/v1/panel')
                || (str_starts_with($route->uri(), 'api/v1/auth') && $route->uri() !== 'api/v1/auth/login'),
        ));
    }

    public function test_there_are_operator_routes_to_check(): void
    {
        $this->assertNotEmpty($this->operatorRoutes());
    }

    public function test_every_operator_route_is_authenticated_and_tenant_scoped(): void
    {
        foreach ($this->operatorRoutes() as $route) {
            $middleware = $route->gatherMiddleware();
            $label = implode('|', $route->methods()).' /'.$route->uri();

            $this->assertContains('auth:panel', $middleware, "{$label} is not authenticated");
            $this->assertContains('panel.workspace', $middleware, "{$label} does not set the current workspace");
        }
    }

    public function test_the_tenant_middleware_runs_after_authentication(): void
    {
        foreach ($this->operatorRoutes() as $route) {
            $middleware = $route->gatherMiddleware();

            $this->assertLessThan(
                array_search('panel.workspace', $middleware, true),
                array_search('auth:panel', $middleware, true),
                '/'.$route->uri().' must authenticate before setting the workspace',
            );
        }
    }

    public function test_any_route_using_the_panel_guard_has_the_tenant_middleware(): void
    {
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (in_array('auth:panel', $route->gatherMiddleware(), true)) {
                $this->assertContains('panel.workspace', $route->gatherMiddleware(), '/'.$route->uri().' uses auth:panel without the tenant middleware');
            }
        }
    }

    public function test_no_visitor_route_sets_an_operator_workspace(): void
    {
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/v1/widget')) {
                $this->assertNotContains('panel.workspace', $route->gatherMiddleware());
                $this->assertNotContains('auth:panel', $route->gatherMiddleware());
            }
        }
    }
}
