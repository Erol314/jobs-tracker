<?php

declare(strict_types=1);

namespace App\Assessment;

use App\Ai\AgentCli;
use App\Demo\Demo;
use App\Models\AppSetting;
use App\Usage\AiTask;
use App\Usage\AiUsage;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Runs the Claude Code command-line program on this machine, signed in with the owner's subscription (no API key).
 * It runs headless with only this app's MCP tools: no shell, files or web, since posting text is untrusted.
 */
class ClaudeCodeCli implements AgentCli
{
    /** The program to run: the path from the settings, else `claude` on the PATH, else the usual install places. */
    #[\Override]
    public function binary(): ?string
    {
        if (Demo::on()) {
            return null; // the public demo starts no programs, and in the browser it cannot
        }
        $configured = AppSetting::current()->claude_cli_path;
        if (filled($configured)) {
            return $this->runs($configured) ? $configured : null;
        }

        $onPath = (new ExecutableFinder)->find('claude');
        if ($onPath !== null) {
            return $onPath;
        }

        $home = Arr::first([getenv('HOME'), $_SERVER['HOME'] ?? null, getenv('USERPROFILE')], filled(...));
        if (! is_string($home)) {
            return null;
        }
        $claude = windows_os() ? 'claude.exe' : 'claude';
        foreach (["{$home}/.local/bin/{$claude}", "{$home}/.claude/local/{$claude}"] as $path) {
            if ($this->runs($path)) {
                return $path;
            }
        }

        // The copy inside an editor extension (VS Code, Cursor...): the newest version wins.
        $bundled = [];
        foreach (['.vscode', '.vscode-server', '.cursor', '.windsurf'] as $editor) {
            $extension = "{$home}/{$editor}/extensions/anthropic.claude-code-*";
            $found = glob("{$extension}/resources/native-binary/{$claude}");
            $bundled = [...$bundled, ...($found === false ? [] : $found)];
        }
        $bundled = array_values(array_filter($bundled, $this->runs(...)));
        usort($bundled, fn (string $a, string $b) => strnatcmp($b, $a));

        return $bundled[0] ?? null;
    }

    /** Windows has no such mark on a file, and PHP then says no to claude.cmd, which is what npm installs. */
    private function runs(string $path): bool
    {
        return is_file($path) && (windows_os() || is_executable($path));
    }

    /**
     * Runs one prompt to the end. Returns null on success, otherwise what went wrong, in a line the owner can act on.
     *
     * @param  AiTask  $for  what the run is for, for the usage ledger
     *
     * @throws AiPaused
     */
    #[\Override]
    #[\NoDiscard]
    public function run(string $prompt, AiTask $for, ?string $model = null): ?string
    {
        AiUse::ensureNotPaused();
        $binary = $this->binary();
        if ($binary === null) {
            return filled(AppSetting::current()->claude_cli_path)
                ? 'The Claude Code path in Claude settings does not point to a program.'
                : 'Claude Code was not found on this computer. Install it, or set its path in Claude settings.';
        }

        $command = [
            $binary, '-p',
            '--mcp-config', json_encode(['mcpServers' => ['jobs-tracker' => [
                'command' => PHP_BINARY,
                'args' => [base_path('artisan'), 'mcp:start', 'jobs-tracker'],
            ]]], JSON_THROW_ON_ERROR),
            '--strict-mcp-config',
            '--tools', '',
            '--allowedTools', 'mcp__jobs-tracker',
            '--setting-sources', 'project',
            '--no-session-persistence',
            '--output-format', 'json',
        ];
        if (filled($model)) {
            array_push($command, '--model', $model);
        }

        // An empty folder of its own, so no project's CLAUDE.md or settings are picked up.
        $dir = storage_path('app/claude-code');
        File::ensureDirectoryExists($dir);

        $started = microtime(true);
        try {
            $process = Process::path($dir)->timeout(self::TIMEOUT)->input($prompt)->start($command);
            while ($process->running()) {
                if (AiUse::paused()) {
                    $process->stop(5); // the owner paused AI use: end the run now, not in 20 minutes
                    throw new AiPaused;
                }
                $process->ensureNotTimedOut();
                Sleep::for(1)->second();
            }
            $result = $process->wait();
        } catch (ProcessTimedOutException) {
            return 'Claude Code took longer than '.intdiv(self::TIMEOUT, 60).' minutes and was stopped.';
        }
        $out = json_decode($result->output(), true);
        $ms = (int) round((microtime(true) - $started) * 1000);

        if (is_array($out) && ($out['is_error'] ?? false) !== true && $result->successful()) {
            $this->record($out, $for, $model, $ms, null);

            return null;
        }
        $reason = is_array($out) && is_string($out['result'] ?? null) && trim($out['result']) !== ''
            ? $out['result']
            : (filled($result->errorOutput()) ? trim($result->errorOutput()) : trim($result->output()));

        $reason = $reason !== '' ? $reason : 'exit code '.$result->exitCode();

        $error = 'Claude Code stopped: '.str($reason)->squish()->limit(300);
        if (is_array($out)) {
            $this->record($out, $for, $model, $ms, $error); // a run that failed half-way has still used tokens
        }

        return $error;
    }

    /**
     * Writes the run's tokens and cost to the usage ledger, from what Claude Code reported for each model it used.
     *
     * @param  array<mixed>  $out  Claude Code's JSON result
     */
    private function record(array $out, AiTask $for, ?string $model, int $ms, ?string $error): void
    {
        $tokens = ['input' => 0, 'output' => 0, 'cache_write' => 0, 'cache_read' => 0];
        $main = null;
        $most = -1.0;
        foreach (is_array($out['modelUsage'] ?? null) ? $out['modelUsage'] : [] as $name => $use) {
            if (! is_array($use)) {
                continue;
            }
            foreach (['input' => 'inputTokens', 'output' => 'outputTokens', 'cache_write' => 'cacheCreationInputTokens',
                'cache_read' => 'cacheReadInputTokens'] as $ours => $theirs) {
                $tokens[$ours] += is_int($use[$theirs] ?? null) ? $use[$theirs] : 0;
            }
            // Claude Code hands small side tasks to a cheaper model: the run is named after the one that cost most.
            $cost = is_numeric($use['costUSD'] ?? null) ? (float) $use['costUSD'] : 0.0;
            if ($cost > $most) {
                [$main, $most] = [(string) $name, $cost];
            }
        }
        $total = is_numeric($out['total_cost_usd'] ?? null) ? (float) $out['total_cost_usd'] : null;

        AiUsage::record($for, AiUsage::CLAUDE_CODE, $main ?? $model ?? 'unknown', $tokens, $total, $ms,
            is_string($out['stop_reason'] ?? null) ? $out['stop_reason'] : null, $error);
    }
}
