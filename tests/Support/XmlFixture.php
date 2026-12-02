<?php

declare(strict_types=1);

namespace iswilson\CanadaPost\Tests\Support;

/**
 * Helper for creating variations of XML fixtures.
 */
final class XmlFixture
{
    /**
     * Return XML with first instance of matching element emptied.
     */
    public static function withEmptyElement(string $xml, string $elementName): string
    {
        $doc = self::load($xml);

        self::findFirst($doc, $elementName)->textContent = '';

        return self::unload($doc);
    }

    /**
     * Return XML with first instance of matching element removed.
     */
    public static function withoutElement(string $xml, string $elementName): string
    {
        $doc = self::load($xml);

        self::findFirst($doc, $elementName)->remove();

        return self::unload($doc);
    }

    /**
     * Return XML with text replaced on first instance of matching element.
     */
    public static function withElementText(string $xml, string $elementName, string $replacement): string
    {
        $doc = self::load($xml);

        self::findFirst($doc, $elementName)->textContent = $replacement;

        return self::unload($doc);
    }

    /**
     * Return first instance of element in provided XML.
     */
    public static function loadFirstElement(string $xml, string $elementName): \DOMElement
    {
        return self::findFirst(self::load($xml), $elementName);
    }

    /**
     * Load provided XML string into DOMDocument.
     */
    public static function load(string $xml, bool $preserveWhitespace = true): \DOMDocument
    {
        $doc = new \DOMDocument();
        $doc->preserveWhiteSpace = $preserveWhitespace;

        // Suppress libxml errors while reading data.
        $previousSetting = libxml_use_internal_errors(true);
        $loaded = $doc->loadXML($xml);
        libxml_clear_errors();
        libxml_use_internal_errors($previousSetting);
        if (!$loaded) {
            throw new \InvalidArgumentException('Failed to parse XML into DOMDocument.');
        }

        return $doc;
    }

    /**
     * Remove whitespace from XML string.
     */
    public static function compact(string $xml): string
    {
        return self::unload(self::load($xml, false));
    }

    /**
     * Build XML string from provided DOMDocument.
     */
    private static function unload(\DOMDocument $doc): string
    {
        // Save without XML declaration.
        $xml = $doc->saveXML($doc->documentElement);
        if ($xml === false) {
            throw new \LogicException('Failed to build XML from DOMDocument.');
        }

        return $xml;
    }

    /**
     * Return first instance of specified element.
     */
    private static function findFirst(\DOMDocument $doc, string $elementName): \DOMElement
    {
        return $doc->getElementsByTagName($elementName)->item(0)
            ?? throw new \InvalidArgumentException(sprintf(
                'Could not find element in provided XML: %s.',
                $elementName,
            ));
    }
}
