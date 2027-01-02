<?php

declare(strict_types=1);

namespace App\Cv;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Smalot\PdfParser\Parser as PdfParser;
use Throwable;
use ZipArchive;

/**
 * Turns an uploaded CV file into plain text for Claude. Bullets of Word/ODT lists become "- " lines. The page header
 * comes first and the footer last, as many CVs keep the name and contact details there.
 */
class CvTextExtractor
{
    public const EXTENSIONS = ['pdf', 'docx', 'odt', 'md', 'markdown', 'txt'];

    /** @throws CvExtractionFailed */
    public function extract(string $path, string $extension): string
    {
        $extension = strtolower($extension);

        try {
            $text = match ($extension) {
                'pdf' => (new PdfParser)->parseFile($path)->getText(),
                'docx' => $this->docx($path),
                'odt' => $this->odt($path),
                'md', 'markdown', 'txt' => $this->plain($path),
                default => throw new CvExtractionFailed("Unsupported file type .{$extension}."),
            };
        } catch (CvExtractionFailed $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new CvExtractionFailed('Could not read this file. Is it damaged or password-protected?', previous: $e);
        }

        $text = $this->normalize($text);
        if ($text === '') {
            throw new CvExtractionFailed('No text found in this file (a scanned PDF?). Paste the text instead.');
        }

        return $text;
    }

    private function plain(string $path): string
    {
        $text = (string) file_get_contents($path);
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? $text;

        return mb_check_encoding($text, 'UTF-8') ? $text : mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
    }

    private const WORD = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private function docx(string $path): string
    {
        [$document, $parts] = $this->zipXml($path, 'word/document.xml', '#^word/(header|footer)\d*\.xml$#');
        $parts['word/document.xml'] = $document;
        $order = fn (string $name) => match (true) {
            str_starts_with($name, 'word/header') => 0,
            $name === 'word/document.xml' => 1,
            default => 2,
        };
        uksort( // headers, then the text, then footers, each kind in file order
            $parts,
            fn ($a, $b) => $order($a) === $order($b) ? strnatcmp($a, $b) : $order($a) <=> $order($b),
        );

        $texts = [];
        foreach ($parts as $xpath) {
            $xpath->registerNamespace('w', self::WORD);
            $xpath->registerNamespace('mc', 'http://schemas.openxmlformats.org/markup-compatibility/2006');
            $lines = [];
            // Word saves a text box twice, the second time (mc:Fallback) for old versions of Word: read it once.
            foreach ($this->elements($xpath, '//w:p[not(ancestor::mc:Fallback)]') as $p) {
                $line = '';
                foreach ($this->elements($xpath, './/w:t | .//w:tab | .//w:br | .//w:cr', $p) as $node) {
                    if ($this->wordParagraph($node) !== $p) {
                        continue; // a text box's paragraph inside this one: visited on its own
                    }
                    $line .= match ($node->localName) {
                        't' => $node->textContent,
                        'tab' => "\t",
                        default => "\n",
                    };
                }
                $isListItem = $this->elements($xpath, './w:pPr/w:numPr', $p) !== [];
                $lines[] = ($isListItem && trim($line) !== '' ? '- ' : '').$line;
            }
            $texts[] = implode("\n", $lines);
        }

        return $this->withoutRepeats($texts);
    }

    /** The paragraph that holds this run of text most closely. */
    private function wordParagraph(DOMNode $node): ?DOMNode
    {
        for ($at = $node->parentNode; $at !== null; $at = $at->parentNode) {
            if ($at->localName === 'p' && $at->namespaceURI === self::WORD) {
                return $at;
            }
        }

        return null;
    }

    private function odt(string $path): string
    {
        [$content, $parts] = $this->zipXml($path, 'content.xml', '#^styles\.xml$#');
        // The page header and footer are in styles.xml: <style:header>, <style:header-first>, <style:footer>, …
        $styles = $parts['styles.xml'] ?? null;
        $page = fn (string $kind) => $styles === null ? [] : array_map(
            fn (DOMElement $part) => $this->odtLines($styles, $part),
            $this->elements($styles, "//*[local-name() = 'master-page']/*[starts-with(local-name(), '{$kind}')]"),
        );

        return $this->withoutRepeats([...$page('header'), $this->odtLines($content), ...$page('footer')]);
    }

    private function odtLines(DOMXPath $xpath, ?DOMNode $context = null): string
    {
        $xpath->registerNamespace('text', 'urn:oasis:names:tc:opendocument:xmlns:text:1.0');
        $lines = [];
        foreach ($this->elements($xpath, './/text:p | .//text:h', $context ?? $xpath->document) as $p) {
            $line = $this->odtText($p);
            $isListItem = $this->elements($xpath, 'ancestor::text:list-item', $p) !== [];
            $lines[] = ($isListItem && trim($line) !== '' ? '- ' : '').$line;
        }

        return implode("\n", $lines);
    }

    /**
     * The parts' text in order, each part once: a first-page header and the default one often say the same.
     *
     * @param  list<string>  $texts
     */
    private function withoutRepeats(array $texts): string
    {
        $kept = [];
        foreach ($texts as $text) {
            $key = trim((string) preg_replace('/\s+/u', ' ', $text));
            if ($key !== '' && ! isset($kept[$key])) {
                $kept[$key] = $text;
            }
        }

        return implode("\n\n", $kept);
    }

    private function odtText(DOMNode $node): string
    {
        $out = '';
        foreach ($node->childNodes as $child) {
            if (! $child instanceof DOMElement) {
                $out .= $child->textContent;

                continue;
            }
            $out .= match ($child->localName) {
                's' => str_repeat(' ', max(1, (int) $child->getAttribute('text:c'))),
                'tab' => "\t",
                'line-break' => "\n",
                'p', 'h' => '', // nested paragraphs are visited on their own
                default => $this->odtText($child),
            };
        }

        return $out;
    }

    /** @return list<DOMElement> */
    private function elements(DOMXPath $xpath, string $query, ?DOMNode $context = null): array
    {
        $found = [];
        $nodes = $xpath->query($query, $context);
        foreach ($nodes === false ? [] : $nodes as $node) {
            if ($node instanceof DOMElement) {
                $found[] = $node;
            }
        }

        return $found;
    }

    /**
     * The document's main XML part, and the parts whose names match $more (by name inside the file), ready for XPath.
     *
     * @return array{0: DOMXPath, 1: array<string, DOMXPath>}
     */
    private function zipXml(string $path, string $main, string $more): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new CvExtractionFailed('Could not open this file. Is it really a .docx or .odt?');
        }
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if ($name !== false && preg_match($more, $name) === 1) {
                $names[] = $name;
            }
        }
        $read = function (string $name) use ($zip): ?DOMXPath {
            $xml = $zip->getFromName($name);
            if ($xml === false || $xml === '') {
                return null;
            }
            $dom = new DOMDocument;
            $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

            return new DOMXPath($dom);
        };
        $document = $read($main);
        $parts = array_filter(array_combine($names, array_map($read, $names)));
        $zip->close();
        if ($document === null) {
            throw new CvExtractionFailed('This file has no document text inside.');
        }

        return [$document, $parts];
    }

    private function normalize(string $text): string
    {
        $text = str_replace(["\r\n", "\r", "\u{00A0}"], ["\n", "\n", ' '], $text);
        $text = preg_replace('/[ \t]+$/m', '', $text) ?? $text;
        $text = preg_replace('/\n{3,}/', "\n\n", $text) ?? $text;

        return trim($text);
    }
}
