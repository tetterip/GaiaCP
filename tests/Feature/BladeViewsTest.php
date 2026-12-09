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
}
