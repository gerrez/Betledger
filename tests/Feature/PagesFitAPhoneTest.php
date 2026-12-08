<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Every main page, with the demo data, has nothing that makes it wider than a 375 px phone
 * (F1 in the November 2026 UX review). Without a browser in the test suite this checks the
 * markup for the two causes: a table with `sr-only` (a table ignores its 1 px width), and a
 * fixed width above the phone's content width that neither scrolls nor hides on phones.
 */
class PagesFitAPhoneTest extends TestCase
{
    use RefreshDatabase;

    /** A 375 px phone less the page's 20 px side padding on each side. */
    private const PHONE_CONTENT_WIDTH = 335;

    private const TABLE_ELEMENTS = ['table', 'caption', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td'];

    /** Classes that keep a wide descendant from widening the page on a phone. */
    private const CONTAINING_CLASSES = ['overflow-x-auto', 'overflow-auto', 'overflow-x-scroll', 'overflow-scroll', 'hidden', 'max-sm:hidden', 'max-md:hidden', 'max-lg:hidden'];

    public function test_no_main_page_has_markup_that_widens_it_past_a_phone(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::query()->where('email', DemoDataSeeder::DEMO_EMAIL)->sole();
        $bet = $user->bets()->firstOrFail();
        $this->actingAs($user);

        $urls = [
            ...array_map(fn (array $route): string => route($route[0]), AppShellTest::appRoutes()),
            route('bets.show', $bet),
            route('bets.edit', $bet),
        ];

        foreach ($urls as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertIsString($html);

            $this->assertSame([], $this->tooWideForAPhone($html), "{$url} has markup wider than a phone.");
        }
    }

    public function test_the_check_finds_a_hidden_table_and_an_unscrolled_wide_element(): void
    {
        $this->assertSame(
            ['table with sr-only', 'div min-w-[640px] that neither scrolls nor hides on phones', 'p w-[28rem] that neither scrolls nor hides on phones'],
            $this->tooWideForAPhone('<main><table class="sr-only"><tr><td>1</td></tr></table><div class="min-w-[640px]"></div><p class="w-[28rem]"></p></main>'),
        );
        $this->assertSame([], $this->tooWideForAPhone(
            '<main><div class="sr-only"><table><tr><td>1</td></tr></table></div>'
            .'<div class="overflow-x-auto"><table class="min-w-[640px]"></table></div>'
            .'<div class="max-md:hidden"><div class="w-[500px]"></div></div>'
            .'<div class="w-[335px] md:w-[28rem] lg:min-w-[900px]"></div></main>'
        ));
    }

    /**
     * What in the page would widen it on a phone, one line each.
     *
     * @return list<string>
     */
    private function tooWideForAPhone(string $html): array
    {
        $document = new DOMDocument;
        libxml_use_internal_errors(true);
        $document->loadHTML($html);
        libxml_clear_errors();

        $problems = [];

        foreach ((new DOMXPath($document))->query('//*[@class]') ?: [] as $element) {
            if (! $element instanceof DOMElement) {
                continue;
            }

            $classes = $this->classes($element);

            if (in_array('sr-only', $classes, true) && in_array($element->tagName, self::TABLE_ELEMENTS, true)) {
                $problems[] = "{$element->tagName} with sr-only";
            }

            foreach ($classes as $class) {
                if (preg_match('/^(?:min-)?w-\[(\d+(?:\.\d+)?)(px|rem)\]$/', $class, $width) === 1
                    && (float) $width[1] * ($width[2] === 'rem' ? 16 : 1) > self::PHONE_CONTENT_WIDTH
                    && ! $this->isContainedOnPhones($element)) {
                    $problems[] = "{$element->tagName} {$class} that neither scrolls nor hides on phones";
                }
            }
        }

        return $problems;
    }

    private function isContainedOnPhones(DOMElement $element): bool
    {
        for ($node = $element; $node instanceof DOMElement; $node = $node->parentNode) {
            if (array_intersect($this->classes($node), self::CONTAINING_CLASSES) !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function classes(DOMElement $element): array
    {
        return preg_split('/\s+/', trim($element->getAttribute('class')), flags: PREG_SPLIT_NO_EMPTY) ?: [];
    }
}
