<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SpecialtyRequest;
use App\Models\Specialty;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SpecialtyController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(): View
    {
        return view('admin.specialties.index', [
            'specialties' => Specialty::withCount('doctorProfiles')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.specialties.form', ['specialty' => new Specialty(['status' => 'active'])]);
    }

    public function store(SpecialtyRequest $request): RedirectResponse
    {
        $specialty = Specialty::create($request->validated() + ['slug' => \Illuminate\Support\Str::slug($request->input('name'))]);
        $this->audit->record('specialty.created', $specialty, new: $specialty->only('name', 'status'));

        return redirect()->route('admin.specialties.index')->with('success', 'Specialty created.');
    }

    public function edit(Specialty $specialty): View
    {
        return view('admin.specialties.form', ['specialty' => $specialty]);
    }

    public function update(SpecialtyRequest $request, Specialty $specialty): RedirectResponse
    {
        $original = $specialty->only('name', 'description', 'icon', 'status');
        $specialty->update($request->validated());
        $this->audit->recordChanges('specialty.updated', $specialty, $original);

        return redirect()->route('admin.specialties.index')->with('success', 'Specialty updated.');
    }

    /** Specialties in use are archived, never deleted, so doctor profiles and history keep their reference. */
    public function destroy(Specialty $specialty): RedirectResponse
    {
        if ($specialty->doctorProfiles()->exists()) {
            $specialty->update(['status' => 'archived']);
            $this->audit->record('specialty.archived', $specialty);

            return back()->with('success', 'This specialty has doctors assigned, so it was archived instead of deleted. It is hidden from patients.');
        }

        $specialty->delete();
        $this->audit->record('specialty.deleted', $specialty, old: $specialty->only('name'));

        return back()->with('success', 'Specialty deleted.');
    }
}
