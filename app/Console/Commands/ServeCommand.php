<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\UploadError;
use Illuminate\Foundation\Console\ServeCommand as BaseServeCommand;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'serve')]
class ServeCommand extends BaseServeCommand
{
    /**
     * @return list<string>
     */
    #[\Override]
    protected function serverCommand(): array
    {
        /** @var array<int, string> $command */
        $command = parent::serverCommand();

        $flags = [];
        $uploadMax = UploadError::iniBytes('upload_max_filesize');
        if ($uploadMax > 0 && $uploadMax < UploadError::MIN_SERVE_UPLOAD_BYTES) {
            $flags[] = '-d';
            $flags[] = 'upload_max_filesize=12M';
        }

        $postMax = UploadError::iniBytes('post_max_size');
        if ($postMax > 0 && $postMax < UploadError::MIN_SERVE_POST_BYTES) {
            $flags[] = '-d';
            $flags[] = 'post_max_size=16M';
        }

        if ($flags !== []) {
            $pos = array_search('-S', $command, true);
            if ($pos !== false) {
                array_splice($command, $pos, 0, $flags);
            }
        }

        return array_values($command);
    }
}
