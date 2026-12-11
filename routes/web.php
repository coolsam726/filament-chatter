<?php

use FilamentChatter\Http\Controllers\AttachmentController;
use FilamentChatter\Http\Controllers\EmailActionController;
use FilamentChatter\Http\Controllers\InboundEmailController;
use FilamentChatter\Http\Controllers\StylesheetController;
use Illuminate\Support\Facades\Route;

Route::get('/filament-chatter/chatter.css', StylesheetController::class)->name('filament-chatter.styles');

Route::get('/chatter/attachments/{attachment}', [AttachmentController::class, 'download'])->name('chatter.attachments.download');
Route::get('/chatter/attachments/{attachment}/preview', [AttachmentController::class, 'preview'])->name('chatter.attachments.preview');
Route::get('/chatter/email/{message}/view', [EmailActionController::class, 'view'])->name('chatter.email.view');
Route::get('/chatter/email/{message}/follow', [EmailActionController::class, 'follow'])->name('chatter.email.follow');
Route::get('/chatter/email/{message}/unfollow', [EmailActionController::class, 'unfollow'])->name('chatter.email.unfollow');
Route::post('/chatter/inbound-email', [InboundEmailController::class, 'store'])->name('chatter.inbound');
Route::post('/chatter/bounces', [InboundEmailController::class, 'bounce'])->name('chatter.bounces');
