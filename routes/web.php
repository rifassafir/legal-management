<?php

use App\Filament\Resources\FileCaseResource;
use App\Models\FileCase;
use Illuminate\Support\Facades\Route;

/*
| The app lives in the Filament panel at /admin. The bare domain and a few
| memorable short paths redirect there, so people can type e.g.
| office.example.com/tasks or share office.example.com/files/LXT-2026-0042.
| (302s on purpose — they can be changed later without browsers caching them.)
*/

Route::redirect('/', '/admin');

// Laravel's auth middleware sends guests to the route named "login".
Route::redirect('/login', '/admin/login')->name('login');

Route::redirect('/files', '/admin/file-cases');
Route::redirect('/tasks', '/admin/tasks');
Route::redirect('/leave', '/admin/leave-requests');
Route::redirect('/attendance', '/admin/my-attendance');
Route::redirect('/appointments', '/admin/appointments');
Route::redirect('/help', '/admin/help');

// Open a file by its case number. Signed-in users only; the file page still
// applies the normal permission / branch checks.
Route::get('/files/{caseNo}', function (string $caseNo) {
    $file = FileCase::where('case_no', strtoupper($caseNo))->firstOrFail();

    return redirect(FileCaseResource::getUrl('view', ['record' => $file], panel: 'admin'));
})->middleware(['web', 'auth'])->where('caseNo', '[A-Za-z0-9\-]+')->name('files.by-case-no');
