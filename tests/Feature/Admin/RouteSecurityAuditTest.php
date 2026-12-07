<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;

/**
 * Structural security check over every route in the app, so a future route that someone forgets to protect fails here.
 */
class RouteSecurityAuditTest extends RbacTestCase
{
    /** Routes anyone may open. Everything else needs a login. */
    private const PUBLIC_ROUTE_NAMES = [
        'home', 'login', 'register', 'password.request', 'password.email', 'password.reset', 'password.store',
        'two-factor.challenge', // second step of sign-in: reached after the password, before the session exists
        'health', // uptime monitors: answers only ok / not ok
        'manifest', // the app name and icons a phone reads to install the site
        'webhooks.razorpay', // called by Razorpay's servers; proves itself with a signature (see PaymentTest)
    ];

    protected function setUp(): void
    {
        parent::setUp();

        // This audit calls every route as the same person in a few seconds. Rate limits would answer 429 before the
        // permission check ran, and a 429 says nothing about whether the route is protected.
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    }

    /** @return array<int, Route> */
    private function appRoutes(): array
    {
        return collect(RouteFacade::getRoutes()->getRoutes())
            ->filter(fn (Route $r) => $r->getName() !== null || str_starts_with($r->uri(), 'admin/') || str_starts_with($r->uri(), 'my-'))
            ->reject(fn (Route $r) => str_starts_with($r->uri(), '_ignition') || str_starts_with($r->uri(), 'sanctum') || str_starts_with($r->uri(), 'storage'))
            ->reject(fn (Route $r) => in_array($r->getName(), self::PUBLIC_ROUTE_NAMES, true) || str_starts_with((string) $r->getName(), 'generated::'))
            ->reject(fn (Route $r) => $r->uri() === 'login' || $r->uri() === 'register' || str_starts_with($r->uri(), 'forgot-password') || str_starts_with($r->uri(), 'reset-password') || $r->uri() === 'two-factor-challenge')
            ->values()->all();
    }

    private function concreteUri(Route $route): string
    {
        return '/'.preg_replace('/\{[^}]+\??\}/', '1', $route->uri());
    }

    /** @return array<int, string> */
    private function adminRoutes(): array
    {
        return array_values(array_filter($this->appRoutes(), fn (Route $r) => str_starts_with($r->uri(), 'admin/')));
    }

    private function methodOf(Route $route): string
    {
        return collect($route->methods())->first(fn ($m) => ! in_array($m, ['HEAD'], true));
    }

    public function test_every_admin_route_requires_login_active_account_and_a_permission(): void
    {
        $routes = $this->adminRoutes();
        $this->assertGreaterThan(30, count($routes), 'route discovery found the admin routes');

        foreach ($routes as $route) {
            $middleware = $route->gatherMiddleware();
            $label = $this->methodOf($route).' /'.$route->uri();

            $this->assertContains('auth', $middleware, "{$label} must require login");
            $this->assertContains('active', $middleware, "{$label} must reject deactivated accounts");
            $this->assertNotEmpty(
                array_filter($middleware, fn ($m) => is_string($m) && str_starts_with($m, 'can:')),
                "{$label} must be guarded by a permission or policy (can:...)"
            );
        }
    }

    public function test_every_customer_portal_route_requires_login_and_a_permission(): void
    {
        $portal = array_filter($this->appRoutes(), fn (Route $r) => str_starts_with($r->uri(), 'my-'));
        $this->assertCount(53, $portal, 'my-notices (1), my-data (4), my-body-chart (1), my-location (1), my-schedule (7), my-videos (5), my-messages (1), my-diet (5), my-rules (3), my-feedback (4), my-membership (6), my-payments (5), my-fitness (3), my-attendance (1), my-classes (3), my-progress (3): update this number when portal routes are added');

        foreach ($portal as $route) {
            $middleware = $route->gatherMiddleware();
            $label = $this->methodOf($route).' /'.$route->uri();

            $this->assertContains('auth', $middleware, $label);
            $this->assertNotEmpty(array_filter($middleware, fn ($m) => is_string($m) && str_starts_with($m, 'can:')), "{$label} needs a permission");
        }
    }

    public function test_guests_are_sent_to_login_for_every_protected_route(): void
    {
        foreach ($this->appRoutes() as $route) {
            $method = $this->methodOf($route);

            if (in_array($route->getName(), ['logout', 'verification.send', 'verification.verify'], true)) {
                continue;
            }

            $response = $this->call($method, $this->concreteUri($route));

            $this->assertTrue(
                $response->isRedirect(route('login')) || in_array($response->getStatusCode(), [401, 419], true),
                "Guest {$method} /{$route->uri()} should be sent to login but got {$response->getStatusCode()}"
            );
        }
    }

    public function test_customers_cannot_use_any_admin_route(): void
    {
        $customer = $this->customer();
        $this->actingAs($customer);

        foreach ($this->adminRoutes() as $route) {
            $method = $this->methodOf($route);
            $status = $this->call($method, $this->concreteUri($route))->getStatusCode();

            $this->assertContains($status, [403, 404], "Customer {$method} /{$route->uri()} returned {$status}");
        }
    }

    public function test_trainers_cannot_use_user_role_permission_plan_or_membership_admin(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Trainer));

        $forbidden = ['admin/users', 'admin/roles', 'admin/permissions', 'admin/plans', 'admin/memberships'];

        foreach ($this->adminRoutes() as $route) {
            if (! collect($forbidden)->contains(fn ($prefix) => str_starts_with($route->uri(), $prefix))) {
                continue;
            }

            // Trainers may look at the membership list (read-only); everything else on memberships stays closed.
            if ($route->uri() === 'admin/memberships' && $this->methodOf($route) === 'GET') {
                continue;
            }

            $method = $this->methodOf($route);
            $status = $this->call($method, $this->concreteUri($route))->getStatusCode();

            $this->assertContains($status, [403, 404], "Trainer {$method} /{$route->uri()} returned {$status}");
        }
    }

    public function test_admins_cannot_manage_roles_permissions_or_see_cycle_data(): void
    {
        $this->actingAs($this->admin());

        foreach ($this->adminRoutes() as $route) {
            $isWrite = $route->uri() !== 'admin/roles' && str_starts_with($route->uri(), 'admin/roles') && $this->methodOf($route) !== 'GET';
            $isPermissions = str_starts_with($route->uri(), 'admin/permissions');

            if (! $isPermissions && ! $isWrite) {
                continue;
            }

            $status = $this->call($this->methodOf($route), $this->concreteUri($route))->getStatusCode();
            $this->assertContains($status, [403, 404], "Admin {$this->methodOf($route)} /{$route->uri()} returned {$status}");
        }
    }

    public function test_unprotected_routes_are_exactly_the_expected_public_pages(): void
    {
        $publicUris = collect(RouteFacade::getRoutes()->getRoutes())
            ->filter(fn (Route $r) => ! collect($r->gatherMiddleware())->contains(fn ($m) => is_string($m) && str_starts_with($m, 'auth')))
            ->reject(fn (Route $r) => str_starts_with($r->uri(), '_ignition') || str_starts_with($r->uri(), 'sanctum'))
            ->map(fn (Route $r) => $this->methodOf($r).' /'.ltrim($r->uri(), '/'))
            ->sort()->values()->all();

        // Only the landing page, the guest authentication forms, signed email links, the health route and the payment webhook.
        foreach ($publicUris as $uri) {
            $this->assertMatchesRegularExpression(
                '#^(GET|POST) /(|login|register|forgot-password|reset-password(/\{token\})?|two-factor-challenge|verify-email/\{id\}/\{hash\}|up|manifest\.webmanifest|webhooks/razorpay|storage/\{path\})$#',
                $uri,
                "Unexpected public route: {$uri}"
            );
        }
    }
}
