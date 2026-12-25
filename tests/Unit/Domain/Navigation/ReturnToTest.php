<?php

namespace Tests\Unit\Domain\Navigation;

use App\Domain\Navigation\ReturnTo;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ReturnToTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function accepted(): array
    {
        return [
            'the bets list' => ['/bets'],
            'a filtered list' => ['/bets?status=settled&search=liverpool&bookmaker=3&page=2'],
            'a list that was opened from statistics' => ['/bets?status=settled&sport=1&back=%2Fstatistics%3Frange%3D30d'],
            'statistics' => ['/statistics'],
            'charts with filters' => ['/charts?range=year&sport=1'],
            'statistics with filters' => ['/statistics?range=30d&sport=1&by=bookmaker'],
        ];
    }

    #[DataProvider('accepted')]
    public function test_it_accepts_relative_urls_of_the_pages_one_comes_back_from(string $url): void
    {
        $this->assertSame($url, ReturnTo::sanitize($url));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function refused(): array
    {
        return [
            'nothing' => [null],
            'empty' => [''],
            'not a string' => [['/bets']],
            'another site' => ['https://evil.example/bets'],
            'protocol-relative' => ['//evil.example/bets'],
            'backslash trick' => ['/\\evil.example'],
            'another page of the app' => ['/settings/profile'],
            'a bet' => ['/bets/5'],
            'a lookalike path' => ['/bets-export'],
            'a fragment' => ['/bets#top'],
            'a line break' => ["/bets\r\nLocation: https://evil.example"],
            'a space' => ['/bets ?x=1'],
            'a scheme' => ['javascript:alert(1)'],
            'too long' => ['/bets?search='.str_repeat('a', 2000)],
        ];
    }

    #[DataProvider('refused')]
    public function test_it_refuses_everything_else(mixed $url): void
    {
        $this->assertNull(ReturnTo::sanitize($url));
    }

    /**
     * @return array<string, array{string|null, string, bool}>
     */
    public static function labels(): array
    {
        return [
            'statistics' => ['/statistics?range=30d', 'Back to statistics', true],
            'charts' => ['/charts?range=year', 'Back to charts', true],
            'a bets list' => ['/bets?status=settled', 'Back to bets', false],
            'another site' => ['https://evil.example/statistics', 'Back to bets', false],
            'nothing' => [null, 'Back to bets', false],
        ];
    }

    #[DataProvider('labels')]
    public function test_it_names_the_page_and_tells_a_report_from_a_bets_list(?string $url, string $label, bool $isReport): void
    {
        $this->assertSame($label, ReturnTo::label($url));
        $this->assertSame($isReport, ReturnTo::isReport($url));
    }
}
