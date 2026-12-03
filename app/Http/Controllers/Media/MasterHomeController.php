<?php

declare(strict_types=1);

namespace App\Http\Controllers\Media;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

final class MasterHomeController extends Controller
{
    public function index(): View
    {
        return view('media.master.index');
    }
}
