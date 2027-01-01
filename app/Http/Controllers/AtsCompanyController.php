<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Discovery\AtsCompanies;
use App\Discovery\Boards;
use App\Discovery\Boards\CompanyBoard;
use App\Models\AtsCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The companies a company board source (Greenhouse, Ashby, Lever, Workable, Rippling) reads: search them, add one,
 * switch one off.
 */
class AtsCompanyController extends Controller
{
    private const PER_PAGE = 50;

    private const EXAMPLES = [
        'greenhouse' => 'https://job-boards.greenhouse.io/acme',
        'ashby' => 'https://jobs.ashbyhq.com/acme',
        'lever' => 'https://jobs.lever.co/acme',
        'workable' => 'https://apply.workable.com/acme/',
        'rippling' => 'https://ats.rippling.com/acme/jobs',
    ];

    public function index(Request $request, string $board): Response
    {
        $b = $this->board($board);
        AtsCompanies::ensureLoaded($b->key());
        $q = $request->string('q', '', strict: true)->trim()->value(); // ?q[]= counts as empty
        $like = '%'.addcslashes($q, '%_\\').'%';

        $companies = AtsCompany::where('provider', $b->key())
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('name', 'like', $like)
                ->orWhere('token', 'like', $like)))
            ->orderByRaw('origin = ? desc', [AtsCompany::USER])->orderByRaw('origin = ? desc', [AtsCompany::LEARNED])
            ->orderBy('name')
            ->paginate(self::PER_PAGE)->withQueryString()
            ->through(fn (AtsCompany $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'token' => $c->token,
                'origin' => $c->origin,
                'enabled' => $c->enabled,
                'last_fetched_at' => $c->last_fetched_at,
                'gone' => $c->gone_at !== null,
                'board_url' => $b->publicUrl($c->token),
            ]);

        return Inertia::render('Sources/Companies', [
            'board' => ['key' => $b->key(), 'name' => $b->name(), 'example' => self::EXAMPLES[$b->key()] ?? ''],
            'companies' => $companies,
            'counts' => AtsCompanies::counts($b->key()),
            'q' => $q,
        ]);
    }

    /** Adds a company from its board address, once its board host confirms the board exists. */
    public function store(Request $request, string $board): RedirectResponse
    {
        $b = $this->board($board);
        $request->validate(['input' => ['required', 'string', 'max:500']]);
        $token = $b::tokenFromInput($request->string('input')->value());
        if ($token === null) {
            throw ValidationException::withMessages(['input' => __(
                "Paste the company's :name board address, such as :example.",
                ['name' => $b->name(), 'example' => self::EXAMPLES[$b->key()] ?? ''],
            )]);
        }
        $probe = $b->probe($token);
        if ($probe['status'] !== 'ok') {
            throw ValidationException::withMessages(['input' => $probe['status'] === 'missing'
                ? __('No :name job board at that address.', ['name' => $b->name()])
                : __(':name could not be reached to check the board. Try again in a minute.', ['name' => $b->name()])]);
        }

        $company = AtsCompany::firstOrNew(['provider' => $b->key(), 'token' => $token]);
        $company->fill([
            'name' => $probe['name'] ?? $company->name ?? $token,
            'origin' => AtsCompany::USER, 'enabled' => true, 'misses' => 0, 'gone_at' => null,
        ])->save();

        return back();
    }

    public function update(Request $request, string $board, AtsCompany $company): RedirectResponse
    {
        $b = $this->board($board);
        abort_unless($company->provider === $b->key(), 404);
        $request->validate(['enabled' => ['required', 'boolean']]);
        $company->update(['enabled' => $request->boolean('enabled')]);

        return back();
    }

    private function board(string $key): CompanyBoard
    {
        $board = Boards::all()[$key] ?? null;
        abort_unless($board instanceof CompanyBoard, 404);

        return $board;
    }
}
