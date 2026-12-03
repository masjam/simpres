<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CoachingTriggerType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CoachingRuleRequest;
use App\Models\CoachingRule;
use App\Models\CoachingType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CoachingRuleController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', CoachingRule::class);

        $rules = $this->paginateWithPerPage(
            CoachingRule::query()->with('coachingType:id,name')->latest('id'),
            $request,
            15,
        );

        return Inertia::render('Admin/CoachingRules/Index', [
            'coachingRules' => $rules,
            'coachingTypes' => CoachingType::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'triggerOptions' => collect(CoachingTriggerType::cases())->map(fn (CoachingTriggerType $t) => [
                'value' => $t->value,
                'label' => $t->label(),
            ])->values(),
        ]);
    }

    public function store(CoachingRuleRequest $request): RedirectResponse
    {
        CoachingRule::query()->create($request->validated());

        return to_route('admin.coaching-rules.index')
            ->with('status', 'Aturan pembinaan berhasil ditambahkan.');
    }

    public function update(CoachingRuleRequest $request, CoachingRule $coachingRule): RedirectResponse
    {
        $this->authorize('update', $coachingRule);
        $coachingRule->update($request->validated());

        return to_route('admin.coaching-rules.index')
            ->with('status', 'Aturan pembinaan berhasil diperbarui.');
    }

    public function destroy(CoachingRule $coachingRule): RedirectResponse
    {
        $this->authorize('delete', $coachingRule);
        $coachingRule->delete();

        return to_route('admin.coaching-rules.index')
            ->with('status', 'Aturan pembinaan berhasil dihapus.');
    }
}
