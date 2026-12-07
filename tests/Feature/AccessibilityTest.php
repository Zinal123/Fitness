<?php

namespace Tests\Feature;

use App\Models\Exercise;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\ScheduledExercise;
use App\Models\User;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Tests\Feature\Admin\RbacTestCase;

/**
 * The accessibility basics a machine can check, on the pages people use most (C18): names for every field, button,
 * link and picture, one main heading, unique ids, a way past the menu. It does not replace trying the pages with a
 * keyboard and a screen reader, and it says nothing about colours.
 */
class AccessibilityTest extends RbacTestCase
{
    private function dom(string $html): DOMXPath
    {
        $document = new DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8">'.$html);
        libxml_clear_errors();

        return new DOMXPath($document);
    }

    /** The words a screen reader would have for an element. */
    private function nameOf(DOMXPath $xpath, DOMElement $element): string
    {
        foreach (['aria-label', 'title'] as $attribute) {
            if (trim($element->getAttribute($attribute)) !== '') {
                return trim($element->getAttribute($attribute));
            }
        }

        // Names that Alpine fills in when the page runs, and references to another element.
        if ($element->hasAttribute('aria-labelledby') || $element->hasAttribute('x-text') || $element->hasAttribute(':aria-label')
            || $xpath->query('.//*[@x-text]', $element)->length > 0) {
            return 'filled in';
        }

        $text = trim($element->textContent);

        foreach ($xpath->query('.//img[@alt]|.//*[@aria-label]', $element) as $child) {
            $text .= trim($child->getAttribute('alt').$child->getAttribute('aria-label'));
        }

        return $text;
    }

    /** @return array<int, string> */
    private function problems(string $html): array
    {
        $xpath = $this->dom($html);
        $problems = [];
        $short = fn (DOMElement $e) => mb_substr(preg_replace('/\s+/', ' ', $e->ownerDocument->saveHTML($e)), 0, 160);

        if (trim((string) $xpath->evaluate('string(/html/@lang)')) === '') {
            $problems[] = 'the page does not say what language it is in';
        }

        if (trim((string) $xpath->evaluate('string(//title)')) === '') {
            $problems[] = 'the page has no title';
        }

        foreach ($xpath->query('//img[not(@alt)]') as $image) {
            $problems[] = 'picture without alt: '.$short($image);
        }

        $fields = '//input[not(@type="hidden") and not(@type="submit") and not(@type="button")]|//select|//textarea';

        foreach ($xpath->query($fields) as $field) {
            $id = $field->getAttribute('id');
            $named = trim($field->getAttribute('aria-label').$field->getAttribute('title')) !== ''
                || $field->hasAttribute('aria-labelledby')
                || $xpath->query('ancestor::label', $field)->length > 0
                || ($id !== '' && $xpath->query('//label[@for="'.$id.'"]')->length > 0);

            if (! $named) {
                $problems[] = 'field without a label: '.$short($field);
            }
        }

        foreach ($xpath->query('//button|//a[@href]|//summary') as $control) {
            if ($this->nameOf($xpath, $control) === '') {
                $problems[] = 'button or link without a name: '.$short($control);
            }
        }

        $ids = [];

        foreach ($xpath->query('//*[@id]') as $element) {
            $ids[] = $element->getAttribute('id');
        }

        foreach (array_keys(array_filter(array_count_values($ids), fn ($n) => $n > 1)) as $id) {
            $problems[] = "the id \"{$id}\" is used more than once";
        }

        return $problems;
    }

    /** @param  array<string, string>  $pages  label => url */
    private function assertPagesPass(?User $user, array $pages, bool $signedInLayout): void
    {
        $report = [];

        foreach ($pages as $label => $url) {
            $user ? $this->actingAs($user) : auth()->logout();
            $response = $this->get($url);
            $this->assertSame(200, $response->getStatusCode(), "{$label} should open");
            $html = $response->getContent();
            $problems = $this->problems($html);
            $xpath = $this->dom($html);

            if ($xpath->query('//h1')->length !== 1) {
                $problems[] = 'expected one main heading (h1), found '.$xpath->query('//h1')->length;
            }

            if ($signedInLayout) {
                if ($xpath->query('//a[@href="#main"]')->length !== 1 || $xpath->query('//main[@id="main"]')->length !== 1) {
                    $problems[] = 'no "skip to content" link to the main area';
                }

                if ($xpath->query('//nav[not(@aria-label)]')->length > 0) {
                    $problems[] = 'a menu (nav) without a name';
                }
            }

            foreach ($problems as $problem) {
                $report[] = "{$label}: {$problem}";
            }
        }

        $this->assertSame([], $report, "\n".implode("\n", $report));
    }

    private function member(): User
    {
        $member = $this->customer();
        $plan = MembershipPlan::factory()->create();
        Membership::create(['customer_id' => $member->id, 'plan_id' => $plan->id, 'starts_on' => now()->subDay()->toDateString(), 'ends_on' => now()->addMonth()->toDateString(), 'amount_paid' => 1000, 'payment_method' => 'cash']);
        $exercise = Exercise::factory()->create(['muscle_group' => 'chest']);

        foreach ([true, false] as $own) {
            ScheduledExercise::create(['customer_id' => $member->id, 'exercise_id' => ($own ? Exercise::factory()->create(['muscle_group' => 'chest']) : $exercise)->id, 'day_of_week' => now()->dayOfWeekIso, 'sets' => 3, 'reps' => 10, 'by_member' => $own]);
        }

        return $member;
    }

    /** @param  array<int, string>  $names */
    private function routes(array $names): array
    {
        return collect($names)->mapWithKeys(fn ($name) => [$name => route($name)])->all();
    }

    public function test_the_public_and_sign_in_pages(): void
    {
        $this->assertPagesPass(null, $this->routes(['home', 'login', 'register', 'password.request']), false);
    }

    public function test_the_member_pages(): void
    {
        $this->assertPagesPass($this->member(), $this->routes([
            'dashboard', 'my-schedule', 'my-membership', 'my-membership.requests', 'my-payments', 'my-body-chart', 'my-videos', 'my-classes',
            'my-progress', 'my-fitness', 'my-attendance', 'my-diet', 'my-rules', 'my-messages', 'my-notices', 'my-data', 'my-feedback.index', 'profile.edit',
        ]) + ['a muscle on the body chart' => route('my-body-chart', ['muscle' => 'chest'])], true);
    }

    public function test_the_staff_pages_used_most(): void
    {
        $member = $this->member();

        $this->assertPagesPass($this->admin(), $this->routes([
            'dashboard', 'admin.users.index', 'admin.users.create', 'admin.memberships.index', 'admin.memberships.create',
            'admin.attendance.index', 'admin.exercises.create', 'admin.schedules.index', 'admin.reports.index',
        ]) + ['a client schedule' => route('admin.schedules.show', $member), 'a user' => route('admin.users.show', $member)], true);
    }

    /** Every staff page that opens without picking a record, so a new list page cannot slip through. */
    public function test_every_other_staff_page(): void
    {
        $this->member();
        $staff = $this->superAdmin();
        $pages = [];

        foreach (\Illuminate\Support\Facades\Route::getRoutes() as $route) {
            $uri = $route->uri();

            if (! in_array('GET', $route->methods(), true) || ! str_starts_with($uri, 'admin/') || str_contains($uri, '{')) {
                continue;
            }

            $response = $this->actingAs($staff)->get('/'.$uri);

            // Downloads (CSV) and redirects are not pages.
            if ($response->getStatusCode() === 200 && str_contains((string) $response->headers->get('content-type'), 'text/html')) {
                $pages[$uri] = url($uri);
            }
        }

        $this->assertGreaterThan(35, count($pages), 'the staff pages were found');
        $this->assertPagesPass($staff, $pages, true);
    }

    public function test_the_site_can_be_installed(): void
    {
        $manifest = $this->get(route('manifest'))->assertOk()->assertHeader('content-type', 'application/manifest+json')->json();

        $this->assertSame(config('app.name'), $manifest['name']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertStringEndsWith('/dashboard', $manifest['start_url']);
        $this->assertContains('maskable', array_column($manifest['icons'], 'purpose'));

        foreach ($manifest['icons'] as $icon) {
            $file = public_path('icons/'.basename($icon['src']));
            $this->assertFileExists($file);
            $this->assertSame($icon['sizes'], implode('x', array_slice(getimagesize($file), 0, 2)));
        }

        foreach ([route('login'), route('home')] as $url) {
            $this->get($url)->assertSee(route('manifest'), false)->assertSee('serviceWorker', false)->assertSee('theme-color', false);
        }
    }

    public function test_the_service_worker_never_stores_signed_in_pages(): void
    {
        $worker = file_get_contents(public_path('sw.js'));

        $this->assertStringContainsString("const KEEP = [OFFLINE_PAGE, 'icons/icon-192.png'];", $worker);
        // The only things put in the cache are that list: nothing fetched while browsing is ever saved.
        $this->assertSame(1, substr_count($worker, 'cache.addAll('));
        $this->assertDoesNotMatchRegularExpression('/\.put\(|\.add\(/', $worker);
        $this->assertFileExists(public_path('offline.html'));
    }
}
