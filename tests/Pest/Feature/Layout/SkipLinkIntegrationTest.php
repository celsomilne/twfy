<?php

/**
 * @file
 * The link that lets keyboard and screen reader users skip the header and menu.
 */

require_once __DIR__ . '/../../../PageRenderingIntegrationTestCase.php';

uses(PageRenderingIntegrationTestCase::class);

describe('the skip link', function () {
    beforeEach(function () {
        $document = new DOMDocument();
        $document->loadHTML($this->assertPageRenders(realpath(__DIR__ . '/../../../../www/docs/api/index.php')), LIBXML_NOERROR);
        $this->page = new DOMXPath($document);
    });

    it('is the first link or field on the page, and leads to the content', function () {
        $first = $this->page->query('//body//*[self::a[@href] or self::input or self::button or self::select]')->item(0);

        expect($first->getAttribute('href'))->toBe('#content');
    });

    it('leads to an element after the menu', function () {
        expect($this->page->query('//*[@id="menu"]/following::*[@id="content"]')->length)->toBe(1);
    });
});
