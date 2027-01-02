<?php

use App\Cv\CvTextExtractor;

/** @param  array<string, string>  $parts  name inside the file => XML */
function extractorZip(string $extension, array $parts): string
{
    $path = tempnam(sys_get_temp_dir(), 'cv').'.'.$extension;
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($parts as $name => $xml) {
        $zip->addFromString($name, $xml);
    }
    $zip->close();

    return (new CvTextExtractor)->extract($path, $extension);
}

function wordPart(string $root, string $body): string
{
    return '<?xml version="1.0"?><w:'.$root.' xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"'
        .' xmlns:mc="http://schemas.openxmlformats.org/markup-compatibility/2006"'
        .' xmlns:wps="http://schemas.microsoft.com/office/word/2010/wordprocessingShape"'
        .' xmlns:v="urn:schemas-microsoft-com:vml">'.$body.'</w:'.$root.'>';
}

function wordParagraph(string $text): string
{
    return "<w:p><w:r><w:t>{$text}</w:t></w:r></w:p>";
}

/** A text box the way Word saves it: once for current Word (mc:Choice), once more for old versions (mc:Fallback). */
function wordTextBox(string $text): string
{
    $box = '<w:txbxContent>'.wordParagraph($text).'</w:txbxContent>';

    return '<w:p><w:r><w:t>Experience below.</w:t></w:r><w:r><mc:AlternateContent>'
        ."<mc:Choice Requires=\"wps\"><w:drawing><wps:wsp><wps:txbx>{$box}</wps:txbx></wps:wsp></w:drawing></mc:Choice>"
        ."<mc:Fallback><w:pict><v:shape><v:textbox>{$box}</v:textbox></v:shape></w:pict></mc:Fallback>"
        .'</mc:AlternateContent></w:r></w:p>';
}

it('reads a word text box once, and not as part of the paragraph that holds it', function () {
    $text = extractorZip('docx', [
        'word/document.xml' => wordPart('document', '<w:body>'.wordParagraph('Senior PHP developer')
            .wordTextBox('Skills: PHP, Laravel').'</w:body>'),
    ]);

    expect($text)->toBe("Senior PHP developer\nExperience below.\nSkills: PHP, Laravel");
});

it('reads word headers first and footers last, each text once', function () {
    $header = wordPart('hdr', wordParagraph('Jane Doe · jane@example.test'));

    $text = extractorZip('docx', [
        'word/document.xml' => wordPart('document', '<w:body>'.wordParagraph('Senior PHP developer').'</w:body>'),
        'word/footer1.xml' => wordPart('ftr', wordParagraph('Belgrade, Serbia')),
        'word/header1.xml' => $header,
        'word/header2.xml' => $header, // the first page's header, the same as the others'
        'word/header3.xml' => wordPart('hdr', '<w:p/>'),
    ]);

    expect($text)->toBe("Jane Doe · jane@example.test\n\nSenior PHP developer\n\nBelgrade, Serbia");
});

it('reads odt headers and footers, and a text box once', function () {
    $ns = 'xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0"'
        .' xmlns:style="urn:oasis:names:tc:opendocument:xmlns:style:1.0"'
        .' xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0"'
        .' xmlns:draw="urn:oasis:names:tc:opendocument:xmlns:drawing:1.0"';

    $text = extractorZip('odt', [
        'content.xml' => "<?xml version=\"1.0\"?><office:document-content {$ns}><office:body><office:text>"
            .'<text:p>Senior PHP developer</text:p>'
            .'<text:p><draw:frame><draw:text-box><text:p>Skills: PHP, Laravel</text:p></draw:text-box></draw:frame>'
            .'Experience below.</text:p>'
            .'<text:list><text:list-item><text:p>Built a job tracker</text:p></text:list-item></text:list>'
            .'</office:text></office:body></office:document-content>',
        'styles.xml' => "<?xml version=\"1.0\"?><office:document-styles {$ns}><office:master-styles>"
            .'<style:master-page style:name="Standard">'
            .'<style:header><text:p>Jane Doe · jane@example.test</text:p></style:header>'
            .'<style:header-first><text:p>Jane Doe · jane@example.test</text:p></style:header-first>'
            .'<style:footer><text:p>Belgrade, Serbia</text:p></style:footer>'
            .'</style:master-page></office:master-styles></office:document-styles>',
    ]);

    expect($text)->toBe("Jane Doe · jane@example.test\n\nSenior PHP developer\nExperience below.\n"
        ."Skills: PHP, Laravel\n- Built a job tracker\n\nBelgrade, Serbia");
});
