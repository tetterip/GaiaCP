<?php

namespace Tests\Feature;

use Symfony\Component\Finder\Finder;
use Tests\TestCase;

class BladeViewsTest extends TestCase
{
    /**
     * Blade leaves a directive inside a component tag's attribute as it is, so
     * `<x-filament::button x-on:click="copy(@js($link))">` reaches the browser
     * unchanged and the click does nothing. Use `{{ Js::from($value) }}` there,
     * or keep the value in `x-data` on a plain element.
     */
    public function test_no_component_tag_holds_a_blade_directive_in_an_attribute(): void
    {
        $found = [];

        foreach (Finder::create()->files()->name('*.blade.php')->in([resource_path('views'), base_path('plugins')]) as $file) {
            if (preg_match_all('/<x-[^>]*@(?:js|json)\(/', $file->getContents(), $matches) > 0) {
                $found[] = $file->getRelativePathname();
            }
        }

        $this->assertSame([], $found, 'A component tag does not compile @js() / @json() in its attributes.');
    }

    /**
     * A browser <datalist> (a text input's datalist(), a tags input's suggestions()) is drawn by the browser as a small
     * dark box that ignores the panel's theme and width. Offer the choices in a Select instead (one that also takes a
     * typed value: App\Ai\ChatCompletionsSettings).
     */
    public function test_no_field_suggests_through_the_browsers_own_box(): void
    {
        $found = [];

        foreach (Finder::create()->files()->name('*.php')->in([app_path(), base_path('plugins'), resource_path('views')]) as $file) {
            if (preg_match('/->(?:datalist|suggestions)\(|<datalist\b(?! ?>)/', $file->getContents()) === 1) {
                $found[] = $file->getRelativePathname();
            }
        }

        $this->assertSame([], $found);
    }
}
