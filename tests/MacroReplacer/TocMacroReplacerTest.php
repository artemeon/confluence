<?php

declare(strict_types=1);

namespace Artemeon\Confluence\Tests\MacroReplacer;

use Artemeon\Confluence\MacroReplacer\TocMacroReplacer;
use PHPUnit\Framework\TestCase;

/**
 * #29414: the "toc" macro must be shown as a table of contents linking to the page's headings.
 */
final class TocMacroReplacerTest extends TestCase
{
    public function testReplacesTheMacroWithANestedListAndAddsHeadingIds(): void
    {
        self::assertSame(
            '<nav class="toc"><ul><li><a href="#toc-einfuehrung">Einf&uuml;hrung</a><ul><li><a href="#toc-a-b">A &amp; B</a></li><li><a href="#own">Own</a></li></ul></li><li><a href="#toc-einfuehrung-2">Einf&uuml;hrung</a></li></ul></nav>'
            . '<h1 id="toc-einfuehrung">Einf&uuml;hrung</h1><h2 id="toc-a-b" class="x"><strong>A &amp; B</strong></h2><h2 id="own">Own</h2><h1 id="toc-einfuehrung-2">Einf&uuml;hrung</h1>',
            (new TocMacroReplacer())->replace(
                '<ac:structured-macro ac:name="toc" ac:schema-version="1" data-layout="default" />'
                . '<h1>Einf&uuml;hrung</h1><h2 class="x"><strong>A &amp; B</strong></h2><h2 id="own">Own</h2><h1>Einf&uuml;hrung</h1>',
            ),
        );
    }

    public function testHonorsMinAndMaxLevel(): void
    {
        self::assertSame(
            '<nav class="toc"><ul><li><a href="#toc-b">B</a></li></ul></nav><h1 id="toc-a">A</h1><h2 id="toc-b">B</h2><h3 id="toc-c">C</h3><p>end</p>',
            (new TocMacroReplacer())->replace(
                '<ac:structured-macro ac:name="toc" ac:schema-version="1"><ac:parameter ac:name="minLevel">2</ac:parameter><ac:parameter ac:name="maxLevel">2</ac:parameter></ac:structured-macro>'
                . '<h1>A</h1><h2>B</h2><h3>C</h3><p>end</p>',
            ),
        );
    }

    public function testLeavesContentWithoutTheMacroUntouched(): void
    {
        self::assertSame('<h1>A</h1>', (new TocMacroReplacer())->replace('<h1>A</h1>'));
    }

    public function testRemovesTheMacroWhenThereAreNoHeadings(): void
    {
        self::assertSame('<p>a</p>', (new TocMacroReplacer())->replace('<ac:structured-macro ac:name="toc" /><p>a</p>'));
    }
}
