<?php

declare(strict_types=1);

namespace App\Jobs;

use Anthropic\Core\Exceptions\AnthropicException;
use App\Assessment\AiPaused;
use App\Assessment\ClaudeCodeCli;
use App\Assessment\ClaudeError;
use App\Assessment\ClaudeGateway;
use App\Clippy\ChatCleared;
use App\Clippy\Clippy;
use App\Clippy\PageCoder;
use App\Enums\AiAction;
use App\Enums\AssessmentMode;
use App\Models\AppSetting;
use App\Models\ClippyMessage;
use App\Usage\AiTask;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Writes one answer of Clippy. On its own queue, so a chat never waits behind a long run of job checks. */
class AnswerClippy implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public const QUEUE = 'chat';

    public int $tries = 1;

    /** A short call and a long one, which for a big change to a page takes minutes. */
    public int $timeout = 840;

    private const DECLINED = 'Claude declined to answer that.';

    private const HALF = 'I stopped half-way through that answer. Ask me again, maybe for less at once.';

    private const NOT_HERE = 'I leave this page alone, so that you can always switch my changes off here. '
        .'Open the page you want changed and ask me there.';

    private const UNFINISHED = 'That change did not come out whole, so I left the page as it is. '
        .'Ask me again, maybe for less at once.';

    private const TOO_LONG = 'That change got too long to finish, so I left the page as it is. '
        .'Ask me for a simpler version.';

    /**
     * @param  string|null  $seen  the words of the page the owner has open: resources/js/lib/pageText.ts. They may be
     *                             private and may come from strangers, so they are not kept in the chat, and only
     *                             talk() gets them, never change().
     */
    public function __construct(public int $messageId, public ?string $seen = null)
    {
        $this->onQueue(self::QUEUE);
    }

    public function handle(ClaudeGateway $gateway, ClaudeCodeCli $cli): void
    {
        $answer = ClippyMessage::with('user')->find($this->messageId);
        if ($answer === null || $answer->status !== ClippyMessage::PENDING) {
            return; // the chat was cleared meanwhile
        }
        if ($why = Clippy::unavailable()) {
            $this->finish($answer, null, $why);

            return;
        }
        $answer->update(['status' => ClippyMessage::ANSWERING]);

        try {
            [$text, $error] = $this->talk($answer, $gateway, $cli);
            $reply = Clippy::reply((string) $text);
            if ($error === null && $reply['wants_change']) {
                if ($answer->page === null) {
                    $this->finish($answer, self::NOT_HERE, null);

                    return;
                }
                $this->ensureWanted($answer);
                $answer->update(['text' => $reply['say']]); // shown while the change is being written
                [$text, $error] = $this->change($answer, $gateway, $cli);
                $this->finish($answer, $text, $error);

                return;
            }
            $this->finish($answer, $reply['say'], $error);
        } catch (ChatCleared) {
            return;
        } catch (AiPaused|AnthropicException $e) {
            $this->finish($answer, null, ClaudeError::explain($e));
        }
    }

    /** @throws ChatCleared */
    private function ensureWanted(ClippyMessage $answer): void
    {
        if (ClippyMessage::whereKey($answer->id)->doesntExist()) {
            throw new ChatCleared;
        }
    }

    /**
     * What Clippy says, knowing the board and the page in front of the owner.
     *
     * @return array{string|null, string|null} the answer, and what went wrong
     *
     * @throws ChatCleared
     */
    private function talk(ClippyMessage $answer, ClaudeGateway $gateway, ClaudeCodeCli $cli): array
    {
        $settings = AppSetting::current();
        if ($settings->assessment_mode === AssessmentMode::ClaudeCode) {
            $asked = Clippy::transcript($answer->user, $answer->id);
            $result = $cli->ask($asked, Clippy::system($this->seen), AiTask::of(AiAction::Clippy),
                $settings->default_model,
                eachSecond: fn () => $this->ensureWanted($answer));

            return [$result['text'], $result['error']];
        }
        $result = $gateway->chat((string) $settings->claude_api_key, $settings->default_model,
            Clippy::system($this->seen), Clippy::conversation($answer->user, $answer->id),
            AiTask::of(AiAction::Clippy), Clippy::schema());

        return [$result['text'], match ($result['stop_reason']) {
            'end_turn' => null,
            'refusal' => self::DECLINED,
            default => self::HALF,
        }];
    }

    /**
     * What Clippy writes for the page. A call of its own: it must not see the board, see PageCoder.
     *
     * @return array{string|null, string|null} the line for the owner, and what went wrong
     *
     * @throws ChatCleared
     */
    private function change(ClippyMessage $answer, ClaudeGateway $gateway, ClaudeCodeCli $cli): array
    {
        $settings = AppSetting::current();
        $input = PageCoder::input($answer);
        $wanted = fn () => $this->ensureWanted($answer);
        if ($settings->assessment_mode === AssessmentMode::ClaudeCode) {
            $system = PageCoder::SYSTEM."\n\nAnswer only with a JSON object that matches this JSON schema:\n"
                .json_encode(PageCoder::schema(), JSON_THROW_ON_ERROR);
            $result = $cli->ask($input, $system, AiTask::of(AiAction::Clippy), $settings->default_model, 600, $wanted);
            if ($result['error'] !== null) {
                return [null, $result['error']];
            }
            $data = Clippy::json((string) $result['text']);
        } else {
            $result = $gateway->structured((string) $settings->claude_api_key, $settings->default_model, 'medium',
                PageCoder::SYSTEM, $input, PageCoder::schema(), AiTask::of(AiAction::Clippy), PageCoder::MAX_TOKENS,
                $wanted);
            // Cut off half-way, code would do something else than was meant.
            if (in_array($result['stop_reason'], ['refusal', 'max_tokens'], true)) {
                return [null, $result['stop_reason'] === 'refusal' ? self::DECLINED : self::TOO_LONG];
            }
            $data = $result['stop_reason'] === 'end_turn' ? $result['data'] : null;
        }
        $wanted();
        $said = PageCoder::save($answer, $data);

        return $said === null ? [null, self::UNFINISHED] : [$said, null];
    }

    public function failed(?Throwable $e): void
    {
        $answer = ClippyMessage::find($this->messageId);
        if ($answer?->isOpen()) {
            $this->finish($answer, null, ClaudeError::explain($e));
        }
    }

    private function finish(ClippyMessage $answer, ?string $text, ?string $error): void
    {
        $ok = $error === null && filled($text);
        $answer->update([
            'status' => $ok ? ClippyMessage::DONE : ClippyMessage::FAILED,
            'text' => $ok ? trim((string) $text) : mb_substr($error ?? 'Claude sent an empty answer.', 0, 500),
            'outline' => null, // only needed for writing the answer
        ]);
    }
}
