<?php

use App\Enums\ClosedReason;
use App\Enums\ReplyCategory;
use App\Enums\Stage;
use App\Mail\ReplySuggestion;

it('suggests closing as rejected on a rejection', function (Stage $current) {
    expect(ReplySuggestion::for(ReplyCategory::Rejection, $current))->toBe([Stage::Closed, ClosedReason::Rejected]);
})->with([Stage::Applied, Stage::Interviewing, Stage::Offer]);

it('suggests nothing for a rejection of a closed job', function () {
    expect(ReplySuggestion::for(ReplyCategory::Rejection, Stage::Closed))->toBeNull();
});

it('suggests in process for an interview or a test task', function (ReplyCategory $category) {
    expect(ReplySuggestion::for($category, Stage::Applied))->toBe([Stage::Interviewing, null]);
})->with([ReplyCategory::Interview, ReplyCategory::Assessment]);

it('suggests nothing for an interview when already past applied', function (Stage $current) {
    expect(ReplySuggestion::for(ReplyCategory::Interview, $current))->toBeNull();
})->with([Stage::Interviewing, Stage::Offer, Stage::Closed]);

it('suggests the offer stage on an offer', function () {
    expect(ReplySuggestion::for(ReplyCategory::Offer, Stage::Interviewing))->toBe([Stage::Offer, null])
        ->and(ReplySuggestion::for(ReplyCategory::Offer, Stage::Offer))->toBeNull();
});

it('suggests nothing for acknowledgements, questions and other replies', function (ReplyCategory $category) {
    expect(ReplySuggestion::for($category, Stage::Applied))->toBeNull();
})->with([ReplyCategory::Acknowledgement, ReplyCategory::Question, ReplyCategory::Other]);
