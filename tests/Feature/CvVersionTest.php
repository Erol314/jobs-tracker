<?php

declare(strict_types=1);

use App\Activity\BackgroundActivity;
use App\Assessment\ClaudeGateway;
use App\Enums\AssessmentMode;
use App\Http\UploadError;
use App\Jobs\ExtractCv;
use App\Jobs\SuggestKeywords;
use App\Models\AppSetting;
use App\Models\CvVersion;
use App\Models\JobPosting;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/** A minimal one-page PDF that draws each line with Helvetica. */
function cvPdf(array $lines): string
{
    $ops = "BT /F1 12 Tf 72 720 Td 14 TL\n";
    foreach ($lines as $line) {
        $ops .= '('.addcslashes($line, '()\\').") Tj T*\n";
    }
    $ops .= 'ET';
    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
        '<< /Length '.strlen($ops)." >>\nstream\n{$ops}\nendstream",
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
    ];
    $pdf = "%PDF-1.4\n";
    $offsets = [];
    foreach ($objects as $i => $body) {
        $offsets[] = strlen($pdf);
        $pdf .= ($i + 1)." 0 obj\n{$body}\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
    foreach ($offsets as $o) {
        $pdf .= sprintf("%010d 00000 n \n", $o);
    }

    return $pdf.'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
}

function cvZip(string $name, string $entry, string $xml): UploadedFile
{
    $path = tempFile('cv');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    $zip->addFromString($entry, $xml);
    $zip->close();

    return new UploadedFile($path, $name, null, null, true);
}

function cvDocx(): UploadedFile
{
    $p = fn (string $text, bool $bullet = false) => '<w:p>'.($bullet ? '<w:pPr><w:numPr><w:ilvl w:val="0"/></w:numPr></w:pPr>' : '')
        ."<w:r><w:t>{$text}</w:t></w:r></w:p>";

    return cvZip('Erol CV.docx', 'word/document.xml',
        '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
        .$p('Senior Full-Stack PHP Developer').$p('Laravel &amp; Symfony', true).$p('Vue and React', true)
        .'</w:body></w:document>');
}

beforeEach(function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
});

it('redirects guests', function () {
    auth()->logout();
    $this->get('/cv')->assertRedirect('/login');
    $this->post('/cv', ['text' => 'x'])->assertRedirect('/login');
});

it('imports a pdf, keeps the file and makes it the active cv', function () {
    $file = UploadedFile::fake()->createWithContent('cv.pdf', cvPdf(['Senior PHP Developer', 'Laravel, Vue, React']));

    $this->post('/cv', ['file' => $file, 'notes' => 'first'])->assertRedirect('/cv/1')->assertSessionHasNoErrors();

    $v = CvVersion::sole();
    expect($v->number)->toBe(1)
        ->and($v->label)->toBe('cv')
        ->and($v->text)->toContain('Senior PHP Developer')->toContain('Laravel, Vue, React')
        ->and($v->original_name)->toBe('cv.pdf')
        ->and($v->isActive())->toBeTrue()
        ->and(Profile::current()->cv_text)->toBe($v->text);
    Storage::disk('local')->assertExists($v->file_path);
    $this->get("/cv/{$v->id}/file")->assertOk()->assertDownload('cv.pdf');
});

it('serves pdf and docx files inline for the preview, and nothing else', function () {
    $this->post('/cv', ['file' => UploadedFile::fake()->createWithContent('cv.pdf', cvPdf(['Senior PHP']))]);
    $this->post('/cv', ['file' => cvDocx()]);
    $this->post('/cv', ['file' => UploadedFile::fake()->createWithContent('cv.md', '# PHP')]);
    $this->post('/cv', ['text' => 'Pasted CV']);
    [$pdf, $docx, $md, $pasted] = CvVersion::orderBy('number')->get();

    expect(array_map(fn ($v) => $v->previewKind(), [$pdf, $docx, $md, $pasted]))->toBe(['pdf', 'docx', null, null]);
    $this->get("/cv/{$pdf->id}/preview")->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'inline')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->get("/cv/{$docx->id}/preview")->assertOk()
        ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    $this->get("/cv/{$md->id}/preview")->assertNotFound();
    $this->get("/cv/{$pasted->id}/preview")->assertNotFound();

    $this->get('/cv')->assertInertia(fn ($page) => $page
        ->where('versions.0.preview', null)
        ->where('versions.3.preview', 'pdf')
        ->where('versions.3.text', $pdf->text));
    $this->get("/cv/{$docx->id}")->assertInertia(fn ($page) => $page->where('version.preview', 'docx'));
});

it('imports a docx with list items as bullets', function () {
    $this->post('/cv', ['file' => cvDocx()])->assertSessionHasNoErrors();

    expect(CvVersion::sole()->text)->toBe("Senior Full-Stack PHP Developer\n- Laravel & Symfony\n- Vue and React")
        ->and(CvVersion::sole()->label)->toBe('Erol CV');
});

it('imports an odt', function () {
    $file = cvZip('cv.odt', 'content.xml',
        '<?xml version="1.0"?><office:document-content xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0" xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0"><office:body><office:text>'
        .'<text:h>Erol</text:h><text:p>PHP<text:s/>developer</text:p><text:list><text:list-item><text:p>Laravel</text:p></text:list-item></text:list>'
        .'</office:text></office:body></office:document-content>');

    $this->post('/cv', ['file' => $file])->assertSessionHasNoErrors();

    expect(CvVersion::sole()->text)->toBe("Erol\nPHP developer\n- Laravel");
});

it('imports markdown and pasted text', function () {
    $this->post('/cv', ['file' => UploadedFile::fake()->createWithContent('cv.md', "# Erol\r\n\r\n\r\n\r\n- PHP  \n")]);
    $this->post('/cv', ['text' => 'Pasted CV', 'label' => 'EN short']);

    expect(CvVersion::orderBy('number')->pluck('text')->all())->toBe(["# Erol\n\n- PHP", 'Pasted CV'])
        ->and(CvVersion::firstWhere('number', 2)->label)->toBe('EN short');
});

it('keeps the active cv when asked not to switch', function () {
    $this->post('/cv', ['text' => 'v1', 'activate' => false]);
    $this->post('/cv', ['text' => 'v2', 'activate' => false]);

    // The first version became active anyway: without one Claude has nothing to read.
    expect(Profile::current()->activeCv->number)->toBe(1)->and(Profile::current()->cv_text)->toBe('v1');
});

it('rejects unsupported files, files without text, and an empty form', function () {
    $this->post('/cv', ['file' => UploadedFile::fake()->create('cv.doc', 10)])->assertSessionHasErrors('file');
    $this->post('/cv', ['file' => UploadedFile::fake()->createWithContent('cv.pdf', cvPdf([]))])->assertSessionHasErrors('file');
    $this->post('/cv', ['file' => UploadedFile::fake()->createWithContent('cv.pdf', 'not a pdf')])->assertSessionHasErrors('file');
    $this->post('/cv', [])->assertSessionHasErrors(['file', 'text']);

    expect(CvVersion::count())->toBe(0);
});

it('corrects the text of the active version and the prompt follows', function () {
    $this->post('/cv', ['text' => 'Senoir PHP']);
    $v = CvVersion::sole();

    $this->put("/cv/{$v->id}", ['label' => 'EN', 'notes' => null, 'text' => 'Senior PHP'])->assertSessionHasNoErrors();

    expect(Profile::current()->cv_text)->toBe('Senior PHP');
});

it('switches the active version', function () {
    $this->post('/cv', ['text' => 'old']);
    $this->post('/cv', ['text' => 'new']);
    $old = CvVersion::firstWhere('number', 1);

    $this->post("/cv/{$old->id}/activate");

    expect(Profile::current()->active_cv_version_id)->toBe($old->id)->and(Profile::current()->cv_text)->toBe('old');
});

it('deletes only inactive versions', function () {
    $this->post('/cv', ['file' => UploadedFile::fake()->createWithContent('cv.md', 'old')]);
    $this->post('/cv', ['text' => 'new']);
    [$old, $new] = CvVersion::orderBy('number')->get();

    $this->delete("/cv/{$new->id}")->assertSessionHasErrors('version');
    $this->delete("/cv/{$old->id}")->assertRedirect('/cv');

    expect(CvVersion::pluck('id')->all())->toBe([$new->id]);
    Storage::disk('local')->assertMissing($old->file_path);
});

it('lists versions and shows a version compared with another', function () {
    $this->post('/cv', ['text' => 'PHP developer']);
    $this->post('/cv', ['text' => 'PHP and React developer']);
    [$v1, $v2] = CvVersion::orderBy('number')->get();

    $this->get('/cv')->assertInertia(fn (Assert $page) => $page->component('Cv/Index')
        ->has('versions', 2)->where('versions.0.number', 2)->where('versions.0.is_active', true));

    $this->get("/cv/{$v2->id}?compare={$v1->id}")->assertInertia(fn (Assert $page) => $page->component('Cv/Show')
        ->where('version.text', 'PHP and React developer')->where('compare.text', 'PHP developer')->has('versions', 2));
});

it('records which version was sent to a job', function () {
    $this->post('/cv', ['text' => 'CV']);
    $v = CvVersion::sole();
    $job = JobPosting::create(['title' => 'Laravel dev', 'description' => 'x']);

    $this->post("/jobs/{$job->id}/events", ['type' => 'cv_sent', 'cv_version_id' => $v->id])->assertSessionHasNoErrors();
    $this->post("/jobs/{$job->id}/events", ['type' => 'note', 'cv_version_id' => $v->id])->assertSessionHasErrors('cv_version_id');

    $this->get("/jobs/{$job->id}")->assertInertia(fn (Assert $page) => $page
        ->where('events', fn ($events) => collect($events)->firstWhere('type', 'cv_sent')['cv_version']['number'] === 1)
        ->where('activeCvId', $v->id)->has('cvVersions', 1));
    $this->get("/cv/{$v->id}")->assertInertia(fn (Assert $page) => $page->where('sent.0.title', 'Laravel dev'));
});

it('reports the specific PHP upload error instead of a generic message', function () {
    $path = tempFile('cv-err');
    file_put_contents($path, 'x');

    $iniSize = new UploadedFile($path, 'Resume.pdf', 'application/pdf', UPLOAD_ERR_INI_SIZE, true);
    $this->post('/cv', ['file' => $iniSize])->assertSessionHasErrors([
        'file' => UploadError::message($iniSize),
    ]);
    expect(session('errors')->first('file'))
        ->toContain('too large')
        ->not->toBe('The file failed to upload.')
        ->not->toContain('php.ini');

    $partial = new UploadedFile($path, 'Resume.pdf', 'application/pdf', UPLOAD_ERR_PARTIAL, true);
    $this->post('/cv', ['file' => $partial])->assertSessionHasErrors('file');
    expect(session('errors')->first('file'))->toContain('interrupted');

    @unlink($path);
});

it('shares the upload size limits with the cv index page', function () {
    $this->get('/cv')->assertInertia(fn (Assert $page) => $page
        ->component('Cv/Index')
        ->where('maxFileBytes', UploadError::MAX_CV_BYTES)
        ->where('serverMaxBytes', UploadError::serverLimitBytes()));
});

it('redirects back with a file error when the POST body exceeds post_max_size', function () {
    $postMax = UploadError::iniBytes('post_max_size');
    if ($postMax <= 0) {
        $this->markTestSkipped('post_max_size is unlimited.');
    }

    $headers = ['CONTENT_LENGTH' => (string) ($postMax + 1024)];

    $this->from('/cv')
        ->withServerVariables($headers)
        ->post('/cv')
        ->assertRedirect('/cv')
        ->assertSessionHasErrors('file');
    expect(session('errors')->first('file'))
        ->toContain('too large')
        ->not->toContain('php.ini');

    $this->withServerVariables($headers)
        ->postJson('/cv')
        ->assertStatus(413);
});

describe('a CV that Claude has not read', function () {
    beforeEach(function () {
        AppSetting::current()->update(['claude_api_key' => 'sk-ant-test', 'assessment_mode' => AssessmentMode::Api]);
        $this->actingAs(User::factory()->create());
        $this->cv = CvVersion::create(['number' => 1, 'label' => 'One', 'text' => 'PHP developer']);
        $this->cv->activate();
        $this->state = fn () => $this->cv->refresh()->unread()['state'] ?? null;
    });

    it('says what it waits for', function () {
        expect(($this->state)())->toBe('reading');
        $this->travel(6)->minutes();
        expect(($this->state)())->toBe('unread');
        AppSetting::current()->update(['claude_api_key' => null]);
        expect(($this->state)())->toBe('no_key');
        AppSetting::current()->update(['assessment_mode' => AssessmentMode::ClaudeCode]);
        expect(($this->state)())->toBe('claude_code');
        $this->cv->update(['details' => ['skills' => []], 'skills' => []]);
        expect(($this->state)())->toBeNull();
    });

    it('says what went wrong, stops the progress bar, and reads it again when asked', function () {
        $this->mock(ClaudeGateway::class)->shouldReceive('structured')
            ->andThrow(new RuntimeException('Your credit balance is too low'));
        rescue(fn () => ExtractCv::dispatchSync($this->cv->id), report: false);

        $this->get("/cv/{$this->cv->id}")->assertInertia(fn (Assert $page) => $page
            ->where('version.unread.state', 'failed')
            ->where('version.unread.error', fn (string $error) => str_contains($error, 'credits are used up')));
        $this->get('/job-profile')->assertInertia(fn (Assert $page) => $page
            ->where('profile.active_cv.unread.state', 'failed'));
        expect(BackgroundActivity::current()['tasks'])->toBe([]);

        Queue::fake();
        $this->post("/cv/{$this->cv->id}/read")->assertRedirect();
        Queue::assertPushed(ExtractCv::class, 1);
        expect(($this->state)())->toBe('reading')
            ->and($this->cv->read_error)->toBeNull()
            ->and(array_column(BackgroundActivity::current()['tasks'], 'key'))->toBe(['cv']);
    });

    it('says so when Claude answers with nothing usable', function () {
        $this->mock(ClaudeGateway::class)->shouldReceive('structured')->andReturn(['data' => null]);
        ExtractCv::dispatchSync($this->cv->id);

        expect(($this->state)())->toBe('failed')
            ->and($this->cv->read_error)->toBe('Claude gave no usable answer. Try again.');
    });

    it('forgets the error once Claude reads it', function () {
        $this->cv->update(['read_error' => 'Claude was busy.']);
        $this->mock(ClaudeGateway::class)->shouldReceive('structured')
            ->andReturn(['data' => ['skills' => [['name' => 'PHP']]]]);
        Queue::fake(); // the keyword suggestions that follow
        (new ExtractCv($this->cv->id))->handle(app(ClaudeGateway::class));

        expect($this->cv->refresh()->read_error)->toBeNull()
            ->and($this->cv->unread())->toBeNull();
    });

    it('shows a version being read that is not the active one', function () {
        $this->cv->update(['details' => ['skills' => []], 'skills' => [], 'keyword_suggestions' => []]);
        CvVersion::create(['number' => 2, 'label' => 'Two', 'text' => 'Vue developer']);

        expect(array_column(BackgroundActivity::current()['tasks'], 'key'))->toBe(['cv']);
    });

    it('does not go on about keywords that Claude could not pick', function () {
        $this->cv->update(['details' => ['skills' => []], 'skills' => ['PHP']]);
        expect(array_column(BackgroundActivity::current()['tasks'], 'key'))->toBe(['keywords']);
        (new SuggestKeywords($this->cv->id))->failed(new RuntimeException('no'));

        expect(BackgroundActivity::current()['tasks'])->toBe([]);
    });
});
