@if (is_string(session('status')) && session('status') !== '')
    <div x-data="{ visible: true }" x-show="visible" role="status" class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900">
        <div class="flex items-start justify-between gap-3">
            <p>{{ session('status') }}</p>
            <button type="button" x-on:click="visible = false" class="underline" aria-label="通知を閉じる">閉じる</button>
        </div>
    </div>
@endif
@if (isset($errors) && $errors->any())
    <div role="alert" class="mb-4 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-900">
        <p class="font-semibold">入力内容を確認してください。</p>
        <ul class="mt-2 list-disc space-y-1 pl-5">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
