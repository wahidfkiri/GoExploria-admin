<?php

use Illuminate\Support\Facades\Route;
use Vendor\Individuals\Http\Controllers\App\BlogController;
use Vendor\Individuals\Http\Controllers\App\CollectionController;
use Vendor\Individuals\Http\Controllers\App\DashboardController;
use Vendor\Individuals\Http\Controllers\App\MediaController;
use Vendor\Individuals\Http\Controllers\App\MessageController;
use Vendor\Individuals\Http\Controllers\App\ProfileController;
use Vendor\Individuals\Http\Controllers\App\PublicPageController;
use Vendor\Individuals\Http\Controllers\App\SettingsController;
use Vendor\Individuals\Http\Controllers\App\VideoController;
use Vendor\Individuals\Http\Controllers\Auth\GoogleController;
use Vendor\Individuals\Http\Controllers\Auth\RegisterController;
use Vendor\Individuals\Http\Controllers\Auth\VerificationController;
use Vendor\Individuals\Http\Controllers\Public\DirectoryController;
use Vendor\Individuals\Http\Controllers\Public\ProfilePageController;

/*
|--------------------------------------------------------------------------
| Inscription des particuliers
|--------------------------------------------------------------------------
*/
Route::get('/register', [RegisterController::class, 'start'])->name('individuals.register');
Route::post('/register', [RegisterController::class, 'storeAccount'])
    ->middleware(['guest', 'throttle:individuals-register'])->name('individuals.register.store');

Route::middleware('auth')->prefix('register/step')->name('individuals.register.')->group(function () {
    Route::get('/{step}', [RegisterController::class, 'show'])->whereNumber('step')->name('step');
    Route::post('/{step}', [RegisterController::class, 'save'])->whereNumber('step')
        ->middleware('throttle:individuals-steps')->name('save');
});

Route::get('/register/verify/{id}/{hash}', [VerificationController::class, 'verify'])
    ->middleware(['signed', 'throttle:individuals-sensitive'])->name('individuals.verify');
Route::post('/register/verify/resend', [VerificationController::class, 'resend'])
    ->middleware(['auth', 'throttle:individuals-verify-resend'])->name('individuals.verify.resend');

// Google : remplace les anciennes routes /auth/google (même nom de route).
Route::get('/auth/google', [GoogleController::class, 'redirect'])
    ->middleware('throttle:individuals-oauth')->name('auth.google');
Route::get('/auth/google/callback', [GoogleController::class, 'callback'])
    ->middleware('throttle:individuals-oauth')->name('auth.google.callback');

/*
|--------------------------------------------------------------------------
| Espace personnel /app
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'individual', 'individual.onboarded'])->prefix('app')->name('app.')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('home');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/images', [ProfileController::class, 'images'])
        ->middleware('throttle:individuals-uploads')->name('profile.images');
    Route::delete('/profile/images/{kind}', [ProfileController::class, 'removeImage'])
        ->whereIn('kind', ['avatar', 'cover'])->name('profile.images.remove');

    Route::get('/blogs', [BlogController::class, 'index'])->name('blogs.index');
    Route::get('/blogs/create', [BlogController::class, 'create'])->name('blogs.create');
    Route::post('/blogs', [BlogController::class, 'store'])->middleware('throttle:individuals-uploads')->name('blogs.store');
    Route::get('/blogs/{post}/edit', [BlogController::class, 'edit'])->whereNumber('post')->name('blogs.edit');
    Route::put('/blogs/{post}', [BlogController::class, 'update'])->whereNumber('post')->middleware('throttle:individuals-uploads')->name('blogs.update');
    Route::get('/blogs/{post}/preview', [BlogController::class, 'preview'])->whereNumber('post')->name('blogs.preview');
    Route::delete('/blogs/{post}', [BlogController::class, 'destroy'])->whereNumber('post')->name('blogs.destroy');

    Route::get('/media', [MediaController::class, 'index'])->name('media.index');
    Route::post('/media', [MediaController::class, 'store'])->middleware('throttle:individuals-uploads')->name('media.store');
    Route::put('/media/{media}', [MediaController::class, 'update'])->whereNumber('media')->name('media.update');
    Route::delete('/media/{media}', [MediaController::class, 'destroy'])->whereNumber('media')->name('media.destroy');

    Route::post('/collections', [CollectionController::class, 'store'])->name('collections.store');
    Route::put('/collections/{collection}', [CollectionController::class, 'update'])->whereNumber('collection')->name('collections.update');
    Route::delete('/collections/{collection}', [CollectionController::class, 'destroy'])->whereNumber('collection')->name('collections.destroy');

    Route::get('/videos', [VideoController::class, 'index'])->name('videos.index');
    Route::get('/videos/create', [VideoController::class, 'create'])->name('videos.create');
    Route::post('/videos', [VideoController::class, 'store'])->middleware('throttle:individuals-uploads')->name('videos.store');
    Route::get('/videos/{video}/edit', [VideoController::class, 'edit'])->whereNumber('video')->name('videos.edit');
    Route::put('/videos/{video}', [VideoController::class, 'update'])->whereNumber('video')->middleware('throttle:individuals-uploads')->name('videos.update');
    Route::delete('/videos/{video}', [VideoController::class, 'destroy'])->whereNumber('video')->name('videos.destroy');

    Route::get('/public-page', [PublicPageController::class, 'index'])->name('public-page');

    Route::get('/messages', [MessageController::class, 'index'])->name('messages.index');
    Route::post('/messages/{message}/read', [MessageController::class, 'markRead'])->whereNumber('message')->name('messages.read');
    Route::delete('/messages/{message}', [MessageController::class, 'destroy'])->whereNumber('message')->name('messages.destroy');

    Route::get('/settings', [SettingsController::class, 'edit'])->name('settings');
    Route::put('/settings/email', [SettingsController::class, 'email'])->middleware('throttle:individuals-sensitive')->name('settings.email');
    Route::put('/settings/password', [SettingsController::class, 'password'])->middleware('throttle:individuals-sensitive')->name('settings.password');
    Route::put('/settings/notifications', [SettingsController::class, 'notifications'])->name('settings.notifications');
    Route::put('/settings/privacy', [SettingsController::class, 'privacy'])->name('settings.privacy');
    Route::delete('/settings/account', [SettingsController::class, 'destroy'])->middleware('throttle:individuals-sensitive')->name('settings.destroy');
});

/*
|--------------------------------------------------------------------------
| Pages publiques
|--------------------------------------------------------------------------
*/
Route::get('/individuals', [DirectoryController::class, 'index'])->name('individuals.index');
Route::get('/individuals/discover', [DirectoryController::class, 'discover'])->name('individuals.discover');
Route::get('/sitemaps/individuals.xml', [DirectoryController::class, 'sitemap'])->name('sitemaps.individuals');

Route::get('/individuals/{username}', [ProfilePageController::class, 'show'])
    ->where('username', '[a-z0-9-]{3,40}')->name('individuals.profile');
Route::get('/individuals/{username}/blog/{slug}', [ProfilePageController::class, 'post'])
    ->where(['username' => '[a-z0-9-]{3,40}', 'slug' => '[a-z0-9-]+'])->name('individuals.post');
Route::get('/individuals/{username}/videos/{video}', [ProfilePageController::class, 'video'])
    ->where('username', '[a-z0-9-]{3,40}')->whereNumber('video')->name('individuals.video');
Route::post('/individuals/{username}/contact', [ProfilePageController::class, 'contact'])
    ->where('username', '[a-z0-9-]{3,40}')->middleware('throttle:individuals-contact')->name('individuals.contact');
