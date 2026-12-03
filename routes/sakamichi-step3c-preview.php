<?php

declare(strict_types=1);

use App\Support\Sakamichi\Step3CPreviewNavigation;
use Illuminate\Support\Facades\Route;

// Require once, at top level of routes/web.php. Preview only; not a canonical route.
if (app()->environment('local', 'testing')) {
    Route::get('/__sakamichi/step3c-preview', function () {
        abort_unless(app()->environment('local', 'testing'), 404);

        return view('sakamichi.master.preview', [
            'masterNavigation' => Step3CPreviewNavigation::items(),
            'masterActiveKey' => 'overview',
        ]);
    })->name(Step3CPreviewNavigation::PREVIEW_ROUTE);
}
