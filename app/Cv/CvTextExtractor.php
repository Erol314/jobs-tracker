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

/** Turns an uploaded CV file into plain text for Claude. Bullets of Word/ODT lists become "- " lines. */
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

    private function docx(string $path): string
    {
        $xpath = $this->zipXml($path, 'word/document.xml');
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

        $lines = [];
        foreach ($this->elements($xpath, '//w:body//w:p') as $p) {
            $line = '';
            foreach ($this->elements($xpath, './/w:t | .//w:tab | .//w:br | .//w:cr', $p) as $node) {
                $line .= match ($node->localName) {
                    't' => $node->textContent,
                    'tab' => "\t",
                    default => "\n",
                };
            }
            $isListItem = $this->elements($xpath, './w:pPr/w:numPr', $p) !== [];
            $lines[] = ($isListItem && trim($line) !== '' ? '- ' : '').$line;
        }

        return implode("\n", $lines);
    }

    private function odt(string $path): string
    {
        $xpath = $this->zipXml($path, 'content.xml');
        $xpath->registerNamespace('text', 'urn:oasis:names:tc:opendocument:xmlns:text:1.0');

        $lines = [];
        foreach ($this->elements($xpath, '//text:p | //text:h') as $p) {
            $line = $this->odtText($p);
            $isListItem = $this->elements($xpath, 'ancestor::text:list-item', $p) !== [];
            $lines[] = ($isListItem && trim($line) !== '' ? '- ' : '').$line;
        }

        return implode("\n", $lines);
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

    private function zipXml(string $path, string $entry): DOMXPath
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new CvExtractionFailed('Could not open this file. Is it really a .docx or .odt?');
        }
        $xml = $zip->getFromName($entry);
        $zip->close();
        if ($xml === false || $xml === '') {
            throw new CvExtractionFailed('This file has no document text inside.');
        }

        $dom = new DOMDocument;
        $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($dom);
    }

    private function normalize(string $text): string
    {
        $text = str_replace(["\r\n", "\r", "\u{00A0}"], ["\n", "\n", ' '], $text);
        $text = preg_replace('/[ \t]+$/m', '', $text) ?? $text;
        $text = preg_replace('/\n{3,}/', "\n\n", $text) ?? $text;

        return trim($text);
    }
}
