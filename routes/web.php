<?php

use Illuminate\Support\Facades\Route;
use VermontDevelopment\MailCatcher\Http\Controllers\MailCatcherActionController;
use VermontDevelopment\MailCatcher\Http\Controllers\MailCatcherController;

Route::group([
    'prefix' => config('mail-catcher.routePrefix'),
    'as' => 'mail-catcher.',
    'middleware' => array_merge(['web'], (array) config('mail-catcher.middleware'), ['can:viewMailCatcher']),
], function () {
    // Static routes must stay above {caughtMail}
    Route::get('/', [MailCatcherController::class, 'index'])->name('index');
    Route::get('rows', [MailCatcherController::class, 'rows'])->name('rows');
    Route::get('latest-id', [MailCatcherController::class, 'latestId'])->name('latestId');
    Route::post('mark-read', [MailCatcherActionController::class, 'markRead'])->name('markRead');
    Route::post('mark-unread', [MailCatcherActionController::class, 'markUnread'])->name('markUnread');
    Route::post('delete', [MailCatcherActionController::class, 'destroyMany'])->name('destroyMany');
    Route::post('download', [MailCatcherActionController::class, 'download'])->name('download');

    Route::get('{caughtMail}', [MailCatcherController::class, 'show'])->name('show')->whereNumber('caughtMail');
    Route::get('{caughtMail}/html', [MailCatcherController::class, 'html'])->name('html')->whereNumber('caughtMail');
    Route::get('{caughtMail}/raw', [MailCatcherController::class, 'raw'])->name('raw')->whereNumber('caughtMail');
    Route::get('{caughtMail}/eml', [MailCatcherController::class, 'eml'])->name('eml')->whereNumber('caughtMail');
    Route::get('{caughtMail}/attachments/{index}', [MailCatcherController::class, 'attachment'])
        ->name('attachment')
        ->whereNumber(['caughtMail', 'index']);
    Route::get('{caughtMail}/attachments/{index}/open', [MailCatcherController::class, 'attachmentOpen'])
        ->name('attachmentOpen')
        ->whereNumber(['caughtMail', 'index']);
    Route::post('{caughtMail}/mark-unread', [MailCatcherActionController::class, 'markOneUnread'])
        ->name('markOneUnread')
        ->whereNumber('caughtMail');
    Route::delete('{caughtMail}', [MailCatcherActionController::class, 'destroy'])
        ->name('destroy')
        ->whereNumber('caughtMail');
});
