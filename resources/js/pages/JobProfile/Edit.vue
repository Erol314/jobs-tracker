<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    Check,
    ChevronRight,
    FileText,
    Plus,
    RefreshCw,
    Sparkles,
    X,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import CvHint from '@/components/CvHint.vue';
import CvUnread from '@/components/CvUnread.vue';
import type { Unread } from '@/components/CvUnread.vue';
import Heading from '@/components/Heading.vue';
import HelpTip from '@/components/HelpTip.vue';
import InputError from '@/components/InputError.vue';
import KeywordInput from '@/components/KeywordInput.vue';
import KeywordPreview from '@/components/KeywordPreview.vue';
import LocationTable from '@/components/LocationTable.vue';
import type { LocationRows } from '@/components/LocationTable.vue';
import type { KeywordOption } from '@/components/KeywordInput.vue';
import BlockedCompanies from '@/components/BlockedCompanies.vue';
import type { BlockedCompany } from '@/components/BlockedCompanies.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import { useKeywordPreview } from '@/composables/useKeywordPreview';
import { useUnsavedChangesGuard } from '@/composables/useUnsavedChangesGuard';
import {
    codeOptions,
    countries,
    countryName,
    regionGroups,
    timezones,
} from '@/lib/countries';
import { index as cvIndex, show as showCv } from '@/routes/cv';
import { edit, suggestKeywords, update } from '@/routes/job-profile';

type Route = { route: string; notes: string };
type CvSkill = {
    name: string;
    category: string;
    level: 'core' | 'working' | 'familiar';
    years: number | null;
    evidence: string | null;
};
type CvDetails = {
    residence: { city: string | null; country: string | null };
    timezone: string | null;
    languages: { language: string; level: string | null }[];
    seniority: string | null;
    years_experience: number | null;
    target_roles: string[];
    skills: CvSkill[];
    domains: { name: string; evidence: string | null }[];
    remote_work: string | null;
    education: string[];
};
type Suggestion = { keyword: string; reason: string | null };
type KeywordSuggestions = {
    must_have: Suggestion[];
    too_broad: Suggestion[];
    must_not: Suggestion[];
};
type Profile = {
    citizenships: string[];
    residence_country: string | null;
    timezone: string | null;
    hiring_routes: Route[];
    has_eu_work_authorization: boolean;
    ask_when_route_unsaid: boolean;
    needs_visa_sponsorship: boolean;
    relocation_countries: string[];
    location_rules: LocationRows;
    places: {
        name: string;
        country: string;
        lat: number;
        lng: number;
        radius_km: number;
    }[];
    target_regions: string[];
    priority_countries: string[];
    tz_window_center: string | null;
    tz_window_hours: number | null;
    languages: LanguageRow[];
    active_cv: {
        id: number;
        number: number;
        label: string;
        skills: string[] | null;
        details: CvDetails | null;
        keyword_suggestions: KeywordSuggestions | null;
        unread: Unread | null;
    } | null;
    target_roles: string | null;
    must_have_keywords: string[];
    must_not_keywords: string[];
    min_salary: number | null;
    salary_currency: string | null;
    seniority: string | null;
    seniority_reach_up: number;
    seniority_reach_down: number;
    takes_manager_roles: boolean;
    employment_types: string[];
    dealbreakers: string | null;
    cover_letter_sample: string | null;
};

const props = defineProps<{
    profile: Profile;
    routes: string[];
    seniorities: { value: string; label: string }[];
    languageLevels: string[];
    employmentTypes: { value: string; label: string }[];
    assessmentMode: 'api' | 'claude_code';
    blockedCompanies: BlockedCompany[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Job profile', href: edit() }] },
});

const routeLabels: Record<string, string> = {
    local_employee: 'Employee of a company in my country',
    contractor:
        'Contractor / B2B through my own company or sole-trader registration',
    eor: 'Through an employer-of-record (Deel, Remote.com...)',
};

const joined = (list: string[]) => (list ?? []).join(', ');

type LanguageRow = { language: string; level: string | null };
const rowsText = (rows: LanguageRow[]) =>
    rows
        .map((l) => (l.level ? `${l.language} ${l.level}` : l.language))
        .join(', ');
// The level a CV writes ("B2+", "native speaker") as one of the profile's; vague words ("fluent") stay unknown.
const levelOf = (text: string | null) => {
    const cefr = text?.match(/\b([ABC][12])\b/i)?.[1];
    if (cefr) return cefr.toUpperCase();
    return text && /native|mother tongue|first language/i.test(text)
        ? 'native'
        : null;
};
const p = props.profile;

// One row per known route; only checked rows are sent.
const routeRows = props.routes.map((route) => {
    const saved = (p.hiring_routes ?? []).find((r) => r.route === route);
    return { route, enabled: !!saved, notes: saved?.notes ?? '' };
});

const form = useForm({
    citizenships: joined(p.citizenships),
    residence_country: p.residence_country ?? '',
    timezone: p.timezone ?? '',
    routeRows,
    has_eu_work_authorization: p.has_eu_work_authorization,
    ask_when_route_unsaid: p.ask_when_route_unsaid ?? true,
    needs_visa_sponsorship: p.needs_visa_sponsorship,
    relocation_countries: joined(p.relocation_countries),
    location_rules: { ...p.location_rules } as LocationRows,
    home_city: p.places?.[0]?.name ?? '',
    commute_radius_km: p.places?.[0]?.radius_km ?? 30,
    target_regions: joined(p.target_regions),
    priority_countries: joined(p.priority_countries),
    tz_window_center: p.tz_window_center ?? '',
    tz_window_hours: p.tz_window_hours ?? ('' as number | ''),
    languages: (p.languages ?? []).map((l) => ({ ...l })),
    target_roles: p.target_roles ?? '',
    must_have_keywords: joined(p.must_have_keywords),
    must_not_keywords: joined(p.must_not_keywords),
    min_salary: p.min_salary ?? '',
    salary_currency: p.salary_currency ?? '',
    seniority: p.seniority ?? '',
    seniority_reach_up: p.seniority_reach_up ?? 1,
    seniority_reach_down: p.seniority_reach_down ?? 1,
    takes_manager_roles: p.takes_manager_roles ?? false,
    employment_types: [...(p.employment_types ?? [])],
    dealbreakers: p.dealbreakers ?? '',
    cover_letter_sample: p.cover_letter_sample ?? '',
});

// Skills from the CV as chips: click to add one to the must-have keywords (saved with the form).
const keywordList = computed(() =>
    form.must_have_keywords
        .split(',')
        .map((k) => k.trim().toLowerCase())
        .filter(Boolean),
);
const isKeyword = (skill: string) =>
    keywordList.value.includes(skill.toLowerCase());
const addKeyword = (skill: string) => {
    if (isKeyword(skill)) return;
    const current = form.must_have_keywords.trim().replace(/,$/, '');
    form.must_have_keywords = current ? `${current}, ${skill}` : skill;
};

// What Claude read out of the CV, offered for the fields it can fill. Only differing values are shown.
const details = p.active_cv?.details ?? null;
type Field =
    | 'residence_country'
    | 'home_city'
    | 'timezone'
    | 'languages'
    | 'seniority'
    | 'target_roles';
const cvLanguages: LanguageRow[] = (details?.languages ?? []).map((l) => ({
    language: l.language,
    level: levelOf(l.level),
}));
const suggested: Partial<Record<Field, string>> = details
    ? {
          residence_country: details.residence.country ?? '',
          home_city: details.residence.city ?? '',
          timezone: details.timezone ?? '',
          languages: rowsText(cvLanguages),
          seniority: details.seniority ?? '',
          target_roles: details.target_roles.join(', '),
      }
    : {};
const fieldText = (f: Field) =>
    f === 'languages' ? rowsText(form.languages) : String(form[f] ?? '');
const suggestions = computed(() =>
    (Object.keys(suggested) as Field[])
        .filter((f) => suggested[f] && suggested[f] !== fieldText(f))
        .map((f) => ({ field: f, value: suggested[f]! })),
);
// Shown under each field; empty when the CV has nothing new for it.
const hint = (field: Field) =>
    suggestions.value.find((s) => s.field === field)?.value;
const useSuggestion = (field: Field) => {
    if (field === 'languages')
        form.languages = cvLanguages.map((l) => ({ ...l }));
    else form[field] = suggested[field] ?? '';
};
const useAllSuggestions = () =>
    suggestions.value.forEach((s) => useSuggestion(s.field));

// A CV read before details existed has skill names only.
const cvSkills: CvSkill[] =
    details?.skills ??
    (p.active_cv?.skills ?? []).map((name) => ({
        name,
        category: 'skills',
        level: 'working' as const,
        years: null,
        evidence: null,
    }));
const levelOrder = { core: 0, working: 1, familiar: 2 };

// Skills grouped by category, core ones first.
const skillGroups = computed(() => {
    const groups: Record<string, CvSkill[]> = {};
    for (const s of cvSkills) (groups[s.category] ??= []).push(s);
    return Object.entries(groups).map(([category, list]) => ({
        category,
        skills: [...list].sort(
            (a, b) => levelOrder[a.level] - levelOrder[b.level],
        ),
    }));
});
const skillTitle = (s: CvSkill) =>
    [
        s.level,
        s.years ? `${s.years} yr` : null,
        s.evidence,
        isKeyword(s.name)
            ? 'already a must-have keyword'
            : 'click to add to must-have keywords',
    ]
        .filter(Boolean)
        .join(' · ');

// Keyword autocomplete. Read from the props (not the snapshot p) so new suggestions show without losing edits.
const keywordSuggestions = computed(
    () => props.profile.active_cv?.keyword_suggestions ?? null,
);
const uniqueOptions = (options: KeywordOption[]) => {
    const seen = new Set<string>();
    return options.filter((o) => {
        const k = o.keyword.toLowerCase();
        return seen.has(k) ? false : (seen.add(k), true);
    });
};
const mustHaveOptions = computed(() => {
    const ks = keywordSuggestions.value;
    const broad = new Set(
        (ks?.too_broad ?? []).map((s) => s.keyword.toLowerCase()),
    );
    return uniqueOptions([
        ...(ks?.must_have ?? []).map((s) => ({
            keyword: s.keyword,
            note: s.reason,
            group: 'Claude suggests',
        })),
        ...[...cvSkills]
            .filter((s) => !broad.has(s.name.toLowerCase()))
            .sort((a, b) => levelOrder[a.level] - levelOrder[b.level])
            .map((s) => ({
                keyword: s.name,
                note: `${s.level} · ${s.category}`,
                group: 'From your CV',
            })),
        ...(ks?.too_broad ?? []).map((s) => ({
            keyword: s.keyword,
            note: s.reason,
            group: 'Too broad: lets in jobs without your stack',
            warn: true,
        })),
    ]);
});
const mustNotOptions = computed(() =>
    uniqueOptions(
        (keywordSuggestions.value?.must_not ?? []).map((s) => ({
            keyword: s.keyword,
            note: s.reason,
            group: 'Claude suggests',
        })),
    ),
);
// Claude's picks not in the field yet, offered as one-click chips under it.
const quickPicks = (list: Suggestion[] | undefined, value: string) => {
    const chosen = new Set(
        value
            .split(',')
            .map((k) => k.trim().toLowerCase())
            .filter(Boolean),
    );
    return (list ?? []).filter((s) => !chosen.has(s.keyword.toLowerCase()));
};
const addTo = (
    field: 'must_have_keywords' | 'must_not_keywords',
    k: string,
) => {
    const current = form[field].trim().replace(/,$/, '');
    form[field] = current ? `${current}, ${k}` : k;
};
const suggesting = ref(false);
const refreshSuggestions = () =>
    router.post(
        suggestKeywords(),
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => (suggesting.value = true),
            onFinish: () => (suggesting.value = false),
        },
    );

useUnsavedChangesGuard(() => form.isDirty);

const { current: previewNow, before: previewBefore } = useKeywordPreview(
    () => [form.must_have_keywords, form.must_not_keywords],
    () => [
        joined(props.profile.must_have_keywords),
        joined(props.profile.must_not_keywords),
    ],
);

const submit = () =>
    form
        .transform(({ routeRows, ...data }) => ({
            ...data,
            min_salary: data.min_salary === '' ? null : data.min_salary,
            tz_window_hours:
                data.tz_window_hours === '' ? null : data.tz_window_hours,
            tz_window_center: data.tz_window_center || null,
            hiring_routes: routeRows
                .filter((r) => r.enabled)
                .map(({ route, notes }) => ({ route, notes })),
        }))
        .submit(update());

const countryOptions = codeOptions(countries, 'Countries');
const regionOptions = [
    ...codeOptions(regionGroups, 'Regions'),
    ...countryOptions,
];
// Closed by default: shows whether a sample is set, without its text.
const letterState = computed(() => {
    const words = form.cover_letter_sample.trim().split(/\s+/).filter(Boolean);

    return words.length ? `set, ${words.length} words` : 'optional, not set';
});
const letterSummary =
    'flex cursor-pointer list-none items-center gap-2 px-4 py-3 text-sm font-medium ' +
    '[&::-webkit-details-marker]:hidden';
const intro =
    'Your situation. Claude judges every job against it, so be precise about where you live and how you can be hired.';
const suggestChip =
    'inline-flex items-center gap-1 rounded-full border border-dashed px-2.5 py-0.5 text-xs hover:bg-muted';
const refreshLink =
    'inline-flex items-center gap-1 text-xs text-muted-foreground underline disabled:opacity-50';
const skillChip =
    'inline-flex items-center gap-1 rounded-full border px-3 py-1 text-sm transition-colors';
// Beside the form on wide screens, scrolling on its own when the skills run long.
const cvPanel =
    'grid gap-3 rounded-lg border bg-card p-4 lg:sticky lg:top-4 lg:max-h-[calc(100vh-7rem)] lg:overflow-y-auto';
const err = (key: string) => (form.errors as Record<string, string>)[key];
</script>

<template>
    <Head title="Job profile" />

    <form
        class="mx-auto flex max-w-6xl flex-col gap-8 p-4"
        @submit.prevent="submit"
    >
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading title="Job profile" :description="intro" />
            <Button
                v-if="suggestions.length"
                type="button"
                variant="outline"
                size="sm"
                data-test="fill-from-cv"
                @click="useAllSuggestions"
            >
                <FileText class="size-3.5" />
                Fill {{ suggestions.length }}
                {{ suggestions.length === 1 ? 'field' : 'fields' }} from CV
            </Button>
        </div>

        <div class="grid items-start gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
            <div class="flex min-w-0 flex-col gap-8">
                <section class="grid gap-4 sm:grid-cols-2">
                    <div class="grid content-start gap-2">
                        <Label for="residence_country"
                            >Country of residence</Label
                        >
                        <NativeSelect
                            id="residence_country"
                            v-model="form.residence_country"
                        >
                            <option value="">Not set</option>
                            <option
                                v-for="c in countries"
                                :key="c.code"
                                :value="c.code"
                            >
                                {{ c.name }}
                            </option>
                        </NativeSelect>
                        <CvHint
                            :value="
                                hint('residence_country') &&
                                countryName(hint('residence_country')!)
                            "
                            @use="useSuggestion('residence_country')"
                        />
                        <InputError :message="form.errors.residence_country" />
                    </div>
                    <div class="grid content-start gap-2">
                        <Label for="citizenships">Citizenships</Label>
                        <KeywordInput
                            id="citizenships"
                            v-model="form.citizenships"
                            :options="countryOptions"
                            closed
                            placeholder="Type a country"
                        />
                        <InputError
                            :message="
                                form.errors.citizenships ||
                                err('citizenships.0')
                            "
                        />
                    </div>
                    <div class="grid content-start gap-2">
                        <Label for="timezone">Timezone</Label>
                        <Input
                            id="timezone"
                            v-model="form.timezone"
                            list="timezones"
                            autocomplete="off"
                            placeholder="Europe/Belgrade"
                        />
                        <CvHint
                            :value="hint('timezone')"
                            @use="useSuggestion('timezone')"
                        />
                        <InputError :message="form.errors.timezone" />
                    </div>
                    <div class="grid content-start gap-2">
                        <Label for="relocation_countries"
                            >Would relocate to</Label
                        >
                        <KeywordInput
                            id="relocation_countries"
                            v-model="form.relocation_countries"
                            :options="countryOptions"
                            closed
                            placeholder="Type a country"
                        />
                        <InputError :message="err('relocation_countries.0')" />
                    </div>
                    <label class="flex items-center gap-2 text-sm">
                        <Checkbox
                            :model-value="form.has_eu_work_authorization"
                            @update:model-value="
                                form.has_eu_work_authorization = $event === true
                            "
                        />
                        I am authorized to work in the EU
                    </label>
                    <label class="flex items-center gap-2 text-sm">
                        <Checkbox
                            :model-value="form.needs_visa_sponsorship"
                            @update:model-value="
                                form.needs_visa_sponsorship = $event === true
                            "
                        />
                        I need visa sponsorship to work on-site abroad
                    </label>
                </section>

                <section class="grid gap-2">
                    <Label>How companies can hire me</Label>
                    <ul
                        class="divide-y rounded-md border bg-card"
                        data-test="hiring-routes"
                    >
                        <li
                            v-for="(row, i) in form.routeRows"
                            :key="row.route"
                            class="flex flex-col gap-2 px-3 py-2 sm:min-h-12 sm:flex-row sm:items-center"
                        >
                            <label
                                class="flex flex-1 items-center gap-2 text-sm"
                            >
                                <Checkbox
                                    :model-value="row.enabled"
                                    @update:model-value="
                                        row.enabled = $event === true
                                    "
                                />
                                {{ routeLabels[row.route] ?? row.route }}
                            </label>
                            <Input
                                v-if="row.enabled"
                                v-model="row.notes"
                                class="h-8 sm:w-60"
                                :aria-label="`Notes: ${routeLabels[row.route] ?? row.route}`"
                                placeholder="Notes (e.g. own company)"
                            />
                            <InputError
                                :message="err(`hiring_routes.${i}.route`)"
                            />
                        </li>
                    </ul>
                    <div class="grid gap-1.5 text-sm" data-test="route-unsaid">
                        <p class="text-xs text-muted-foreground">
                            A remote job limited to other countries is kept when
                            it hires in a way ticked above (contractor, employer
                            of record). Employee-only, only when the company is
                            known to hire in your country.
                        </p>
                        <span
                            >When such a posting doesn't say how it hires</span
                        >
                        <div class="flex flex-wrap gap-4">
                            <label class="flex items-center gap-2">
                                <input
                                    v-model="form.ask_when_route_unsaid"
                                    type="radio"
                                    name="ask_when_route_unsaid"
                                    :value="true"
                                />
                                Keep it, marked “ask them”
                            </label>
                            <label class="flex items-center gap-2">
                                <input
                                    v-model="form.ask_when_route_unsaid"
                                    type="radio"
                                    name="ask_when_route_unsaid"
                                    :value="false"
                                />
                                Skip it
                            </label>
                        </div>
                    </div>
                </section>

                <section class="grid gap-4 rounded-lg border bg-card p-4">
                    <div>
                        <h2 class="text-sm font-medium">
                            Where and when you work
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            For each place, tick how you would work there. A job
                            is kept when its place and its work mode meet a
                            ticked box.
                        </p>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid content-start gap-2">
                            <Label for="home_city"
                                >Home city, and how far you commute</Label
                            >
                            <div class="flex items-center gap-2">
                                <Input
                                    id="home_city"
                                    v-model="form.home_city"
                                    placeholder="Belgrade"
                                />
                                <Input
                                    v-model="form.commute_radius_km"
                                    class="w-20"
                                    type="number"
                                    min="0"
                                    max="500"
                                    aria-label="Commute distance in km"
                                />
                                <span class="text-sm text-muted-foreground"
                                    >km</span
                                >
                            </div>
                            <CvHint
                                :value="hint('home_city')"
                                @use="useSuggestion('home_city')"
                            />
                            <InputError
                                :message="
                                    form.errors.home_city ||
                                    (form.errors as Record<string, string>)
                                        .commute_radius_km
                                "
                            />
                        </div>
                        <div class="grid content-start gap-2">
                            <div class="flex items-center gap-1.5">
                                <Label for="target_regions"
                                    >Target regions for remote jobs</Label
                                >
                                <HelpTip label="target regions">
                                    Countries, or EU, EEA or all of Europe.
                                    Remote jobs limited to these are checked for
                                    a contractor or employer-of-record route
                                    instead of being skipped.
                                </HelpTip>
                            </div>
                            <KeywordInput
                                id="target_regions"
                                v-model="form.target_regions"
                                :options="regionOptions"
                                closed
                                placeholder="EU, or a country"
                            />
                            <InputError :message="err('target_regions.0')" />
                        </div>
                        <div class="grid content-start gap-2">
                            <div class="flex items-center gap-1.5">
                                <Label for="priority_countries"
                                    >Rank first</Label
                                >
                                <HelpTip label="rank first">
                                    Jobs at companies in these countries rank
                                    higher in the Inbox.
                                </HelpTip>
                            </div>
                            <KeywordInput
                                id="priority_countries"
                                v-model="form.priority_countries"
                                :options="countryOptions"
                                closed
                                placeholder="Type a country"
                            />
                            <InputError
                                :message="err('priority_countries.0')"
                            />
                        </div>
                        <div class="grid gap-2 sm:col-span-2">
                            <Label>Where you work</Label>
                            <LocationTable
                                v-model="form.location_rules"
                                :home-city="form.home_city"
                                :radius-km="form.commute_radius_km"
                                :country="
                                    form.residence_country
                                        ? (countryName(
                                              form.residence_country,
                                          ) ?? form.residence_country)
                                        : null
                                "
                                :relocation="String(form.relocation_countries)"
                                :regions="String(form.target_regions)"
                            />
                            <InputError :message="err('location_rules')" />
                        </div>
                        <div class="grid gap-2 sm:col-span-2">
                            <div class="flex items-center gap-1.5">
                                <Label for="tz_window_center"
                                    >Working hours window</Label
                                >
                                <HelpTip label="the working hours window">
                                    E.g. Europe/Paris ± 3 for CET ± 3 (empty
                                    timezone: your own). Empty hours: no window.
                                </HelpTip>
                            </div>
                            <div class="flex items-center gap-2">
                                <Input
                                    id="tz_window_center"
                                    v-model="form.tz_window_center"
                                    list="timezones"
                                    autocomplete="off"
                                    class="max-w-56"
                                    :placeholder="
                                        form.timezone || 'Europe/Paris'
                                    "
                                />
                                <span class="text-sm">±</span>
                                <Input
                                    v-model="form.tz_window_hours"
                                    class="w-20"
                                    type="number"
                                    min="0"
                                    max="12"
                                    aria-label="Hours either side"
                                />
                                <span class="text-sm text-muted-foreground"
                                    >hours</span
                                >
                            </div>
                            <p class="text-xs text-muted-foreground">
                                Jobs outside it rank last, and are skipped below
                                a fit of 70.
                            </p>
                            <InputError
                                :message="
                                    form.errors.tz_window_center ||
                                    form.errors.tz_window_hours
                                "
                            />
                        </div>
                    </div>
                </section>

                <section class="grid gap-4 sm:grid-cols-2">
                    <div class="grid content-start gap-2">
                        <Label for="language-0">Languages and level</Label>
                        <div
                            v-for="(row, i) in form.languages"
                            :key="i"
                            class="flex gap-2"
                            data-test="language-row"
                        >
                            <Input
                                :id="`language-${i}`"
                                v-model="row.language"
                                placeholder="English"
                                aria-label="Language"
                            />
                            <NativeSelect
                                v-model="row.level"
                                aria-label="Level"
                                class="w-32"
                            >
                                <option :value="null">Level?</option>
                                <option
                                    v-for="l in languageLevels"
                                    :key="l"
                                    :value="l"
                                >
                                    {{ l === 'native' ? 'Native' : l }}
                                </option>
                            </NativeSelect>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                aria-label="Remove language"
                                @click="form.languages.splice(i, 1)"
                            >
                                <X class="size-4" />
                            </Button>
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            class="justify-self-start"
                            @click="
                                form.languages.push({
                                    language: '',
                                    level: null,
                                })
                            "
                        >
                            <Plus class="size-3.5" />Add a language
                        </Button>
                        <p class="text-sm text-muted-foreground">
                            A job that requires a language you don't list, or a
                            level two steps above yours, is skipped; one step
                            above is kept with a note. A level left unknown
                            never skips a job.
                        </p>
                        <InputError
                            :message="
                                err('languages') ??
                                form.languages
                                    .map((_, i) =>
                                        err(`languages.${i}.language`),
                                    )
                                    .find(Boolean)
                            "
                        />
                        <CvHint
                            :value="hint('languages')"
                            @use="useSuggestion('languages')"
                        />
                    </div>
                    <div class="grid content-start gap-2">
                        <Label for="seniority">Seniority</Label>
                        <NativeSelect id="seniority" v-model="form.seniority">
                            <option value="">Not set</option>
                            <option
                                v-for="s in seniorities"
                                :key="s.value"
                                :value="s.value"
                            >
                                {{ s.label }}
                            </option>
                        </NativeSelect>
                        <CvHint
                            :value="hint('seniority')"
                            @use="useSuggestion('seniority')"
                        />
                        <InputError :message="err('seniority')" />
                        <div
                            class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm"
                            data-test="seniority-reach"
                        >
                            <span>Take jobs up to</span>
                            <Input
                                v-model.number="form.seniority_reach_up"
                                type="number"
                                min="0"
                                max="5"
                                class="h-8 w-16"
                                aria-label="Steps above your level"
                            />
                            <span>steps above and</span>
                            <Input
                                v-model.number="form.seniority_reach_down"
                                type="number"
                                min="0"
                                max="5"
                                class="h-8 w-16"
                                aria-label="Steps below your level"
                            />
                            <span>below your level.</span>
                        </div>
                        <label class="flex items-center gap-2 text-sm">
                            <Checkbox
                                :model-value="form.takes_manager_roles"
                                @update:model-value="
                                    form.takes_manager_roles = $event === true
                                "
                            />
                            I take people-manager roles
                        </label>
                    </div>
                    <div class="grid content-start gap-2">
                        <Label for="min_salary"
                            >Minimum salary (per month)</Label
                        >
                        <div class="flex gap-2">
                            <Input
                                id="min_salary"
                                v-model="form.min_salary"
                                type="number"
                                min="0"
                            />
                            <Input
                                v-model="form.salary_currency"
                                aria-label="Salary currency"
                                class="w-24"
                                placeholder="EUR"
                                maxlength="3"
                            />
                        </div>
                        <InputError
                            :message="
                                form.errors.min_salary ||
                                form.errors.salary_currency
                            "
                        />
                        <p class="text-sm text-muted-foreground">
                            A job whose stated top pay is below this, in this
                            currency, is skipped.
                        </p>
                        <fieldset
                            class="mt-2 grid gap-1 text-sm"
                            data-test="employment-types"
                        >
                            <legend class="mb-1 font-medium">
                                Kinds of job I take
                            </legend>
                            <label
                                v-for="t in employmentTypes"
                                :key="t.value"
                                class="flex items-center gap-2"
                            >
                                <Checkbox
                                    :model-value="
                                        form.employment_types.includes(t.value)
                                    "
                                    @update:model-value="
                                        form.employment_types =
                                            $event === true
                                                ? [
                                                      ...form.employment_types,
                                                      t.value,
                                                  ]
                                                : form.employment_types.filter(
                                                      (v) => v !== t.value,
                                                  )
                                    "
                                />
                                {{ t.label }}
                            </label>
                        </fieldset>
                    </div>
                    <div class="grid content-start gap-2">
                        <Label for="target_roles">Target roles</Label>
                        <Input
                            id="target_roles"
                            v-model="form.target_roles"
                            placeholder="Senior PHP / Laravel developer"
                        />
                        <CvHint
                            :value="hint('target_roles')"
                            @use="useSuggestion('target_roles')"
                        />
                    </div>
                    <div class="grid content-start gap-2">
                        <div class="flex items-center gap-1.5">
                            <Label for="must_have_keywords"
                                >Must-have keywords</Label
                            >
                            <HelpTip label="must-have keywords">
                                Keep them to your core stack: one match is
                                enough to keep a job, and Himalayas searches
                                only the first 5.
                            </HelpTip>
                        </div>
                        <KeywordInput
                            id="must_have_keywords"
                            v-model="form.must_have_keywords"
                            :options="mustHaveOptions"
                            placeholder="php, laravel"
                        />
                        <p class="text-xs text-muted-foreground">
                            A job is kept when it mentions any one of these.
                        </p>
                        <div
                            v-if="keywordSuggestions"
                            class="flex flex-wrap items-center gap-1.5"
                        >
                            <span
                                class="inline-flex items-center gap-1 text-xs text-muted-foreground"
                                ><Sparkles class="size-3.5" /> Claude
                                suggests</span
                            >
                            <button
                                v-for="s in quickPicks(
                                    keywordSuggestions.must_have,
                                    form.must_have_keywords,
                                )"
                                :key="s.keyword"
                                type="button"
                                :class="suggestChip"
                                :title="s.reason ?? undefined"
                                @click="addTo('must_have_keywords', s.keyword)"
                            >
                                <Plus class="size-3" />{{ s.keyword }}
                            </button>
                            <button
                                type="button"
                                :class="refreshLink"
                                :disabled="suggesting"
                                title="Ask Claude for new suggestions from your CV"
                                @click="refreshSuggestions"
                            >
                                <RefreshCw
                                    class="size-3"
                                    :class="suggesting ? 'animate-spin' : ''"
                                />
                                {{ suggesting ? 'asking Claude…' : 'refresh' }}
                            </button>
                        </div>
                        <p
                            v-else-if="
                                details && assessmentMode === 'claude_code'
                            "
                            class="inline-flex items-center gap-1 text-xs text-muted-foreground"
                        >
                            <Sparkles class="size-3.5" /> Claude Code suggests
                            keywords from your CV at the next job check.
                        </p>
                        <div v-else-if="details">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                :disabled="suggesting"
                                @click="refreshSuggestions"
                            >
                                <Sparkles
                                    class="size-3.5"
                                    :class="suggesting ? 'animate-pulse' : ''"
                                />
                                {{
                                    suggesting
                                        ? 'Asking Claude…'
                                        : 'Suggest keywords from my CV'
                                }}
                            </Button>
                        </div>
                    </div>
                    <div class="grid content-start gap-2">
                        <Label for="must_not_keywords">Must-not keywords</Label>
                        <KeywordInput
                            id="must_not_keywords"
                            v-model="form.must_not_keywords"
                            :options="mustNotOptions"
                            placeholder="wordpress"
                        />
                        <div
                            v-if="
                                quickPicks(
                                    keywordSuggestions?.must_not,
                                    form.must_not_keywords,
                                ).length
                            "
                            class="flex flex-wrap items-center gap-1.5"
                        >
                            <span
                                class="inline-flex items-center gap-1 text-xs text-muted-foreground"
                                ><Sparkles class="size-3.5" /> Claude
                                suggests</span
                            >
                            <button
                                v-for="s in quickPicks(
                                    keywordSuggestions?.must_not,
                                    form.must_not_keywords,
                                )"
                                :key="s.keyword"
                                type="button"
                                :class="suggestChip"
                                :title="s.reason ?? undefined"
                                @click="addTo('must_not_keywords', s.keyword)"
                            >
                                <Plus class="size-3" />{{ s.keyword }}
                            </button>
                        </div>
                    </div>
                    <KeywordPreview
                        class="sm:col-span-2"
                        :now="previewNow"
                        :before="previewBefore"
                    />
                </section>

                <div class="grid content-start gap-2">
                    <Label for="dealbreakers">Dealbreakers</Label>
                    <Textarea
                        id="dealbreakers"
                        v-model="form.dealbreakers"
                        rows="2"
                        placeholder="No gambling or crypto, no agency reposts"
                    />
                </div>

                <BlockedCompanies :companies="blockedCompanies" />

                <details
                    class="group rounded-lg border bg-card"
                    data-test="cover-letter-sample"
                >
                    <summary :class="letterSummary">
                        <ChevronRight
                            class="size-4 transition-transform group-open:rotate-90"
                        />
                        A cover letter you wrote
                        <span
                            class="text-xs font-normal text-muted-foreground"
                            >{{ letterState }}</span
                        >
                    </summary>
                    <div class="grid gap-2 px-4 pb-4">
                        <Label for="cover-letter-sample" class="sr-only"
                            >A cover letter you wrote</Label
                        >
                        <Textarea
                            id="cover-letter-sample"
                            v-model="form.cover_letter_sample"
                            rows="6"
                            placeholder="Paste one letter you like. Claude copies its voice, not its facts."
                        />
                        <p class="text-sm text-muted-foreground">
                            Optional. Cover letters on the job page follow its
                            tone, sentence length and the way you introduce
                            yourself.
                        </p>
                    </div>
                </details>
            </div>

            <aside :class="cvPanel" data-test="cv-panel">
                <div class="grid gap-1">
                    <h2 class="text-sm font-medium">From your CV</h2>
                    <p class="text-xs text-muted-foreground">
                        <template v-if="p.active_cv">
                            Claude reads
                            <Link
                                :href="showCv(p.active_cv.id)"
                                class="underline"
                                >v{{ p.active_cv.number }} ·
                                {{ p.active_cv.label }}</Link
                            >.
                        </template>
                        <template v-else>No CV yet.</template>
                        <Link :href="cvIndex()" class="ml-1 underline"
                            >Manage CV versions</Link
                        >
                    </p>
                </div>

                <dl
                    v-if="details"
                    class="grid gap-x-4 gap-y-1 text-sm sm:grid-cols-[auto_1fr]"
                >
                    <template v-if="details.residence.city">
                        <dt class="text-muted-foreground">Lives in</dt>
                        <dd>
                            {{ details.residence.city }},
                            {{ details.residence.country }}
                        </dd>
                    </template>
                    <template v-if="details.years_experience">
                        <dt class="text-muted-foreground">Experience</dt>
                        <dd>
                            {{ details.years_experience }} years{{
                                details.seniority
                                    ? `, ${details.seniority}`
                                    : ''
                            }}
                        </dd>
                    </template>
                    <template v-if="details.domains.length">
                        <dt class="text-muted-foreground">Domains</dt>
                        <dd>
                            {{ details.domains.map((d) => d.name).join(', ') }}
                        </dd>
                    </template>
                    <template v-if="details.remote_work">
                        <dt class="text-muted-foreground">Remote work</dt>
                        <dd>{{ details.remote_work }}</dd>
                    </template>
                </dl>

                <template v-if="skillGroups.length">
                    <p class="text-xs text-muted-foreground">
                        Skills: bold ones are core. Click one to add it to your
                        must-have keywords, then save.
                    </p>
                    <div
                        v-for="group in skillGroups"
                        :key="group.category"
                        class="grid gap-1"
                    >
                        <span
                            class="text-xs text-muted-foreground capitalize"
                            >{{ group.category }}</span
                        >
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="skill in group.skills"
                                :key="skill.name"
                                type="button"
                                :class="[
                                    skillChip,
                                    isKeyword(skill.name)
                                        ? 'border-primary bg-primary/10 text-primary'
                                        : 'hover:bg-muted',
                                    skill.level === 'core'
                                        ? 'font-semibold'
                                        : '',
                                    skill.level === 'familiar'
                                        ? 'text-muted-foreground'
                                        : '',
                                ]"
                                :title="skillTitle(skill)"
                                @click="addKeyword(skill.name)"
                            >
                                {{ skill.name }}
                                <Check
                                    v-if="isKeyword(skill.name)"
                                    class="size-3.5"
                                />
                                <Plus v-else class="size-3.5" />
                            </button>
                        </div>
                    </div>
                </template>
                <CvUnread
                    v-else-if="p.active_cv?.unread"
                    :cv-id="p.active_cv.id"
                    :unread="p.active_cv.unread"
                />
            </aside>
        </div>

        <datalist id="timezones">
            <option v-for="z in timezones" :key="z" :value="z" />
        </datalist>

        <div
            class="sticky bottom-0 -mx-4 flex items-center gap-3 border-t bg-background/95 px-4 py-3 backdrop-blur"
            data-test="save-bar"
        >
            <Button :disabled="form.processing || !form.isDirty">Save</Button>
            <Button
                v-if="form.isDirty"
                type="button"
                variant="ghost"
                :disabled="form.processing"
                @click="form.reset()"
                >Discard</Button
            >
            <span class="text-sm text-muted-foreground">{{
                form.processing
                    ? 'Saving…'
                    : form.isDirty
                      ? 'Unsaved changes'
                      : 'All changes saved'
            }}</span>
        </div>
    </form>
</template>
