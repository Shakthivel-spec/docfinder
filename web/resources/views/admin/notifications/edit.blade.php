@extends(request()->ajax() ? 'layouts.modal' : 'layouts.app')
@section('title', 'Edit template')

@section('content')
    <x-page-header :title="$template->name" />

    <form method="POST" action="{{ route('admin.notifications.update', $template) }}" class="card-pad max-w-2xl space-y-5" data-once>
        @csrf @method('PUT')
        <x-field name="subject" label="Subject" :value="$template->subject" required maxlength="190" />
        <x-textarea name="body" label="Body" :value="$template->body" rows="8" required maxlength="3000" help="Separate paragraphs with a blank line." />
        <div class="rounded-md bg-slate-50 p-4 text-sm">
            <p class="font-medium">Available placeholders</p>
            <p class="mt-2 flex flex-wrap gap-2">@foreach ($placeholders as $ph)<code class="rounded bg-white px-2 py-1 text-xs ring-1 ring-slate-200">{{ $ph }}</code>@endforeach</p>
            <p class="mt-3 text-xs text-ink-muted">Don't add clinical information to templates: emails can be read by anyone with access to the inbox.</p>
        </div>
        <label class="flex items-center gap-3 text-sm"><input type="checkbox" name="is_active" value="1" class="h-5 w-5 rounded border-slate-300 text-brand-600 focus:ring-brand-500" @checked(old('is_active', $template->is_active))> Use this template (otherwise the built-in wording is used)</label>
        <div class="flex justify-end gap-3"><a data-modal-close href="{{ route('admin.notifications.index') }}" class="btn-secondary">Cancel</a><button class="btn-primary">Save template</button></div>
    </form>
@endsection
