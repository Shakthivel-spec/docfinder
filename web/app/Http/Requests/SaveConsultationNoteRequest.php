<?php

namespace App\Http\Requests;

use App\Models\Appointment;
use App\Models\ConsultationNote;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create (POST doctor/appointments/{id}/notes) and update (PATCH doctor/notes/{id}) share these rules.
 * A draft only has to contain *something*; a final note has to be a usable clinical record.
 */
class SaveConsultationNoteRequest extends FormRequest
{
    private const LONG = 5000;

    /**
     * Ownership is checked BEFORE validation so a stranger gets the same 404 whatever they send: a 422 would
     * confirm that the id exists. (The controller still runs ConsultationNotePolicy on the loaded model.)
     */
    public function authorize(): bool
    {
        $user = $this->user();
        $owned = $this->isUpdate()
            ? ConsultationNote::whereKey((int) $this->route('note'))->where('doctor_id', $user->id)->exists()
            : $user->doctorAppointments()->whereKey((int) $this->route('appointment'))->exists();

        abort_unless($owned, 404);

        return true;
    }

    public function rules(): array
    {
        $final = $this->wantsFinal();
        // A PATCH may send only the fields it changes, but none of the required ones may be blanked.
        $required = $final ? ($this->isUpdate() ? ['sometimes', 'required'] : ['required']) : ['nullable'];

        return [
            'status' => [$this->isUpdate() ? 'sometimes' : 'required', Rule::in([ConsultationNote::DRAFT, ConsultationNote::FINAL])],
            'chief_complaints' => [...$required, 'string', 'max:'.self::LONG],
            'symptoms' => ['nullable', 'string', 'max:'.self::LONG],
            'diagnosis' => [...$required, 'string', 'max:'.self::LONG],
            'clinical_observations' => ['nullable', 'string', 'max:'.self::LONG],
            'treatment_plan' => ['nullable', 'string', 'max:'.self::LONG],
            'follow_up_instructions' => ['nullable', 'string', 'max:'.self::LONG],
            'additional_notes' => ['nullable', 'string', 'max:'.self::LONG],
            'follow_up_date' => ['nullable', 'date_format:Y-m-d', ...$this->followUpBound()],
            'prescribed_medicines' => ['nullable', 'array', 'max:30'],
            'prescribed_medicines.*' => ['array'],
            'prescribed_medicines.*.name' => ['required', 'string', 'max:150'],
            'prescribed_medicines.*.dosage' => ['nullable', 'string', 'max:100'],
            'prescribed_medicines.*.frequency' => ['nullable', 'string', 'max:100'],
            'prescribed_medicines.*.duration' => ['nullable', 'string', 'max:100'],
            'prescribed_medicines.*.instructions' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'chief_complaints.required' => 'Chief complaints are required to save the notes.',
            'diagnosis.required' => 'A diagnosis is required to save the notes.',
            'follow_up_date.after_or_equal' => 'The follow-up date cannot be before the consultation date.',
            'prescribed_medicines.*.name.required' => 'Each medicine needs a name.',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            // Only a brand-new draft must have content; an update is judged by what the note already holds.
            if ($this->isUpdate() || $this->wantsFinal() || $validator->errors()->isNotEmpty()) {
                return;
            }
            $hasContent = collect([...ConsultationNote::TEXT_FIELDS, 'follow_up_date'])->contains(fn ($f) => filled($this->input($f)))
                || filled($this->input('prescribed_medicines'));
            if (! $hasContent) {
                $validator->errors()->add('chief_complaints', 'Write something before saving a draft.');
            }
        }];
    }

    /** Saving into an already-final note is always held to the final standard. */
    private function wantsFinal(): bool
    {
        $status = $this->input('status');

        return $status === ConsultationNote::FINAL
            || ($status === null && $this->existingNote()?->isFinal() === true);
    }

    private function isUpdate(): bool
    {
        return $this->route('note') !== null;
    }

    private function existingNote(): ?ConsultationNote
    {
        return $this->isUpdate() ? ConsultationNote::find((int) $this->route('note')) : null;
    }

    /** @return list<string> */
    private function followUpBound(): array
    {
        $appointment = $this->isUpdate()
            ? $this->existingNote()?->appointment
            : Appointment::find((int) $this->route('appointment'));
        $date = $appointment?->startsAtLocal()->format('Y-m-d');

        return $date ? ['after_or_equal:'.$date] : [];
    }
}
