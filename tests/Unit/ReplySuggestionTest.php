<?php

declare(strict_types=1);

use App\Enums\ClosedReason;
use App\Enums\ReplyCategory;
use App\Enums\Stage;
use App\Enums\StageRule;
use App\Enums\Step;
use App\Mail\ReplySuggestion;

it('suggests closing as rejected on a rejection', function (Stage $current) {
    expect(ReplySuggestion::for(ReplyCategory::Rejection, $current))
        ->toBe([Stage::Closed, ClosedReason::Rejected, null]);
})->with([Stage::ToApply, Stage::Applied, Stage::Interviewing, Stage::Offer]);

it('suggests nothing for a rejection of a closed job', function () {
    expect(ReplySuggestion::for(ReplyCategory::Rejection, Stage::Closed))->toBeNull();
});

it('suggests interviewing, with the step, for an interview or a test task', function (ReplyCategory $kind, Step $step) {
    expect(ReplySuggestion::for($kind, Stage::Applied))->toBe([Stage::Interviewing, null, $step]);
})->with([[ReplyCategory::Interview, Step::Screening], [ReplyCategory::Assessment, Step::TestTask]]);

it('suggests nothing for an interview when already past applied', function (Stage $current) {
    expect(ReplySuggestion::for(ReplyCategory::Interview, $current))->toBeNull();
})->with([Stage::Interviewing, Stage::Offer, Stage::Closed]);

it('suggests the offer stage, offer received, on an offer', function () {
    expect(ReplySuggestion::for(ReplyCategory::Offer, Stage::Interviewing))->toBe([Stage::Offer, null, Step::Received])
        ->and(ReplySuggestion::for(ReplyCategory::Offer, Stage::Offer))->toBeNull();
});

it('suggests applied, acknowledged, for an acknowledgement before or just after applying', function () {
    $ack = fn (Stage $stage, ?Step $step = null) => ReplySuggestion::for(ReplyCategory::Acknowledgement, $stage, $step);

    expect($ack(Stage::ToApply))->toBe([Stage::Applied, null, Step::Acknowledged])
        ->and($ack(Stage::Applied))->toBe([Stage::Applied, null, Step::Acknowledged])
        ->and($ack(Stage::Applied, Step::Acknowledged))->toBeNull()
        ->and($ack(Stage::Interviewing))->toBeNull();
});

it('suggests nothing for questions and other replies', function (ReplyCategory $category) {
    expect(ReplySuggestion::for($category, Stage::Applied))->toBeNull();
})->with([ReplyCategory::Question, ReplyCategory::Other]);

it('names the rule that decides each reply', function () {
    expect(ReplySuggestion::rule(ReplyCategory::Acknowledgement, Stage::ToApply))->toBe(StageRule::ApplicationSent)
        ->and(ReplySuggestion::rule(ReplyCategory::Acknowledgement, Stage::Applied))->toBe(StageRule::Acknowledged)
        ->and(ReplySuggestion::rule(ReplyCategory::Assessment, Stage::Applied))->toBe(StageRule::Interview)
        ->and(ReplySuggestion::rule(ReplyCategory::Rejection, Stage::Applied))->toBe(StageRule::Rejection)
        ->and(ReplySuggestion::rule(ReplyCategory::Offer, Stage::Applied))->toBe(StageRule::Offer)
        ->and(ReplySuggestion::rule(ReplyCategory::Question, Stage::Applied))->toBeNull();
});
