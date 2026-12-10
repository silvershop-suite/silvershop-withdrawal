<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\Tests\Control;

use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Looks at the last page of a functional test. Silverstripe's own helper needs the "tidy" extension.
 */
trait ReadsHtml
{
    /**
     * @return list<DOMElement>
     */
    private function elements(string $xpath): array
    {
        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="utf-8"?>' . $this->mainSession->lastContent());

        return array_values(iterator_to_array((new DOMXPath($document))->query($xpath)));
    }

    private function byId(string $id): DOMElement
    {
        $found = $this->elements(sprintf('//*[@id="%s"]', $id));
        $this->assertCount(1, $found, $id);

        return $found[0];
    }
}
