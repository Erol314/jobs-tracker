<?php

declare(strict_types=1);

use App\Console\Commands\ServeCommand;
use App\Support\UploadError;
use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\Console\Input\ArrayInput;

it('resolves artisan serve to the app ServeCommand override', function () {
    $command = app(Kernel::class)->all()['serve'] ?? null;

    expect($command)->toBeInstanceOf(ServeCommand::class);
});

it('splices raised upload limits before -S when PHP defaults are too low', function () {
    $command = expect(app(Kernel::class)->all()['serve'])->toBeInstanceOf(ServeCommand::class)->value;
    $input = new ArrayInput([], $command->getDefinition());
    $command->setInput($input);

    $method = new ReflectionMethod($command, 'serverCommand');
    $args = $method->invoke($command);

    $sPos = array_search('-S', $args, true);
    expect($sPos)->not->toBeFalse();

    $beforeS = array_slice($args, 0, (int) $sPos);
    $uploadMax = UploadError::iniBytes('upload_max_filesize');
    $postMax = UploadError::iniBytes('post_max_size');

    if ($uploadMax > 0 && $uploadMax < UploadError::MIN_SERVE_UPLOAD_BYTES) {
        $idx = array_search('upload_max_filesize=12M', $beforeS, true);
        expect($idx)->not->toBeFalse()
            ->and($beforeS[(int) $idx - 1])->toBe('-d');
    } else {
        expect($beforeS)->not->toContain('upload_max_filesize=12M');
    }

    if ($postMax > 0 && $postMax < UploadError::MIN_SERVE_POST_BYTES) {
        $idx = array_search('post_max_size=16M', $beforeS, true);
        expect($idx)->not->toBeFalse()
            ->and($beforeS[(int) $idx - 1])->toBe('-d');
    } else {
        expect($beforeS)->not->toContain('post_max_size=16M');
    }
});
