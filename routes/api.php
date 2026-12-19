<?php

use App\Http\Controllers\Api\V1\AccountBookingController;
use App\Http\Controllers\Api\V1\AccountController;
use App\Http\Controllers\Api\V1\AccountPackageController;
use App\Http\Controllers\Api\V1\AdController;
use App\Http\Controllers\Api\V1\AppConfigController;
use App\Http\Controllers\Api\V1\AppStatusController;
use App\Http\Controllers\Api\V1\AuctionController;
use App\Http\Controllers\Api\V1\BlogController;
use App\Http\Controllers\Api\V1\BookingController;
use App\Http\Controllers\Api\V1\CenterController;
use App\Http\Controllers\Api\V1\ClinicController;
use App\Http\Controllers\Api\V1\CustomerAuthController;
use App\Http\Controllers\Api\V1\EventController;
use App\Http\Controllers\Api\V1\FarrierController;
use App\Http\Controllers\Api\V1\HomeController;
use App\Http\Controllers\Api\V1\HorseForSaleController;
use App\Http\Controllers\Api\V1\JockeyController;
use App\Http\Controllers\Api\V1\LookupController;
use App\Http\Controllers\Api\V1\Owner\OwnerAuthController;
use App\Http\Controllers\Api\V1\Owner\OwnerBookingController;
use App\Http\Controllers\Api\V1\Owner\OwnerExpenseController;
use App\Http\Controllers\Api\V1\Owner\OwnerPosController;
use App\Http\Controllers\Api\V1\Owner\OwnerScheduleController;
use App\Http\Controllers\Api\V1\Owner\OwnerStableController;
use App\Http\Controllers\Api\V1\Owner\OwnerTeamController;
use App\Http\Controllers\Api\V1\PageController;
use App\Http\Controllers\Api\V1\PushController;
use App\Http\Controllers\Api\V1\RacingController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\ShopController;
use App\Http\Controllers\Api\V1\SilksController;
use App\Http\Controllers\Api\V1\StableController;
use App\Http\Controllers\Api\V1\StallionController;
use App\Http\Controllers\Api\V1\ToolForSaleController;
use App\Http\Controllers\Api\V1\TrackingController;
use App\Http\Controllers\Api\V1\TrainerController;
use App\Http\Controllers\Api\V1\TransferBoardController;
use App\Http\Controllers\Api\V1\VerificationController;
use App\Http\Controllers\Api\V1\VideoLibraryController;
use App\Http\Controllers\Api\V1\ViewController;
use App\Http\Controllers\Api\V1\WebSessionController;
use App\Http\Middleware\EnsureMobileFeature;
use App\Http\Middleware\EnsureStableOwner;
use App\Http\Middleware\SetApiLocale;
use Illuminate\Support\Facades\Route;

// The mobile app's API (public reads; posting with a verified phone; bookings with a signed-in customer). Never the admin API (/api/{panel}/*).
Route::prefix('v1')
    ->name('api.v1.')
    ->middleware([SetApiLocale::class, 'throttle:api-public'])
    ->group(function () {
        Route::get('app-config', AppConfigController::class)->name('app-config');
        // Maintenance, updates, feature switches and popups (admin → Mobile app), per platform/version.
        Route::get('app-status', AppStatusController::class)->name('app-status');
        Route::get('lookups', LookupController::class)->name('lookups');
        Route::get('home', HomeController::class)->name('home');
        Route::get('ads/{placement}', AdController::class)->whereIn('placement', ['horses', 'tools', 'transfers'])->name('ads');

        Route::get('horses-for-sale', [HorseForSaleController::class, 'index'])->name('horses-for-sale.index');
        Route::get('horses-for-sale/{id}', [HorseForSaleController::class, 'show'])->whereNumber('id')->name('horses-for-sale.show');

        Route::get('tools-for-sale', [ToolForSaleController::class, 'index'])->name('tools-for-sale.index');
        Route::get('tools-for-sale/{id}', [ToolForSaleController::class, 'show'])->whereNumber('id')->name('tools-for-sale.show');

        Route::get('farriers', [FarrierController::class, 'index'])->name('farriers.index');
        Route::get('farriers/{id}', [FarrierController::class, 'show'])->whereNumber('id')->name('farriers.show');

        Route::get('jockeys', [JockeyController::class, 'index'])->name('jockeys.index');
        Route::get('jockeys/{id}', [JockeyController::class, 'show'])->whereNumber('id')->name('jockeys.show');
        Route::get('trainers', [TrainerController::class, 'index'])->name('trainers.index');
        Route::get('trainers/{id}', [TrainerController::class, 'show'])->whereNumber('id')->name('trainers.show');

        // Online horse auctions (the website's /auctions). Lots by their number in the auction.
        Route::prefix('auctions')->name('auctions.')->controller(AuctionController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('{slug}', 'show')->name('show');
            Route::get('{slug}/state', 'lotsState')->name('state');
            Route::get('{slug}/lots/{number}', 'lot')->whereNumber('number')->name('lot');
            Route::get('{slug}/lots/{number}/state', 'state')->whereNumber('number')->name('lot.state');
            Route::get('{slug}/lots/{number}/documents/{index}', 'document')->whereNumber(['number', 'index'])->middleware('signed')->name('document');

            Route::middleware(['auth:customer_api', EnsureMobileFeature::class.':auctions', 'throttle:api-account'])->group(function () {
                Route::post('{slug}/register', 'register')->name('register');
                Route::post('{slug}/lots/{number}/bids', 'bid')->whereNumber('number')->name('bid');
                Route::post('{slug}/lots/{number}/watch', 'watch')->whereNumber('number')->name('watch');
                Route::delete('{slug}/lots/{number}/watch', 'unwatch')->whereNumber('number')->name('unwatch');
            });
        });

        Route::get('stallions', [StallionController::class, 'index'])->name('stallions.index');
        Route::get('stallions/{id}', [StallionController::class, 'show'])->whereNumber('id')->name('stallions.show');

        Route::get('transfer-board', [TransferBoardController::class, 'index'])->name('transfer-board.index');
        Route::get('transfer-board/{id}', [TransferBoardController::class, 'show'])->whereNumber('id')->name('transfer-board.show');

        foreach (['stables' => StableController::class, 'clinics' => ClinicController::class, 'centers' => CenterController::class, 'shops' => ShopController::class] as $section => $controller) {
            Route::get($section, [$controller, 'index'])->name("{$section}.index");
            Route::get("{$section}/{slug}", [$controller, 'show'])->name("{$section}.show");
        }

        Route::get('events', [EventController::class, 'index'])->name('events.index');
        Route::get('events/categories', [EventController::class, 'categories'])->name('events.categories');

        Route::get('blog/posts', [BlogController::class, 'index'])->name('blog.posts.index');
        Route::get('blog/posts/{slug}', [BlogController::class, 'show'])->name('blog.posts.show');
        Route::get('blog/categories', [BlogController::class, 'categories'])->name('blog.categories');

        Route::get('videos/folders', [VideoLibraryController::class, 'folders'])->name('videos.folders');
        Route::get('videos/folders/{slug}', [VideoLibraryController::class, 'folder'])->name('videos.folder');
        Route::get('videos/{slug}', [VideoLibraryController::class, 'show'])->name('videos.show');

        Route::get('silks', SilksController::class)->name('silks');

        // Website pages switched on for the app (admin → Mobile app → Pages).
        Route::get('pages/{slug}', [PageController::class, 'show'])->name('pages.show');

        // What people do in the app, for the CRM (by install; a customer's token makes them theirs).
        Route::post('events', [TrackingController::class, 'store'])->middleware('throttle:api-events')->name('events.store');

        // The racing database (scraped and cached, like the website's /racing pages).
        Route::prefix('racing')->name('racing.')->controller(RacingController::class)->group(function () {
            // every search is a request to the source with a visitor-typed name: a tighter limit
            Route::get('search', 'search')->middleware('throttle:api-racing-search')->name('search');
            Route::get('calendar', 'calendar')->name('calendar');
            Route::get('days/{date}', 'day')->where('date', '\d{4}-\d{2}-\d{2}')->name('day');
            Route::get('handicap', 'handicap')->name('handicap');
            Route::get('statistics', 'statistics')->name('statistics');
            Route::get('statistics/leaders', 'leaders')->name('leaders');
            Route::get('races/{page}/{race?}', 'meeting')->whereIn('page', ['results', 'entries', 'card', 'form-guide'])->where('race', '[0-9]{1,10}')->name('meeting');
            Route::get('{entity}/{id}', 'profile')->whereIn('entity', ['horse', 'owner', 'jockey', 'trainer'])->whereNumber('id')->name('profile');
        });

        // Posting from the app: a verified phone (code by WhatsApp, else SMS) instead of the site's captcha.
        // Each refused while its feature is off, the app is in maintenance or below the minimum version.
        $anyPosting = EnsureMobileFeature::class.':post_horse,post_tool,post_farrier,post_transfer,post_jockey,post_trainer';
        Route::post('verification/request', [VerificationController::class, 'request'])->middleware([$anyPosting, 'throttle:api-codes'])->name('verification.request');
        Route::post('verification/verify', [VerificationController::class, 'verify'])->middleware([$anyPosting, 'throttle:api-codes'])->name('verification.verify');
        Route::post('horses-for-sale', [HorseForSaleController::class, 'store'])->middleware([EnsureMobileFeature::class.':post_horse', 'throttle:api-posting'])->name('horses-for-sale.store');
        Route::post('tools-for-sale', [ToolForSaleController::class, 'store'])->middleware([EnsureMobileFeature::class.':post_tool', 'throttle:api-posting'])->name('tools-for-sale.store');
        Route::post('farriers', [FarrierController::class, 'store'])->middleware([EnsureMobileFeature::class.':post_farrier', 'throttle:api-posting'])->name('farriers.store');
        Route::post('jockeys', [JockeyController::class, 'store'])->middleware([EnsureMobileFeature::class.':post_jockey', 'throttle:api-posting'])->name('jockeys.store');
        Route::post('trainers', [TrainerController::class, 'store'])->middleware([EnsureMobileFeature::class.':post_trainer', 'throttle:api-posting'])->name('trainers.store');
        Route::post('transfer-board', [TransferBoardController::class, 'store'])->middleware([EnsureMobileFeature::class.':post_transfer', 'throttle:api-posting'])->name('transfer-board.store');

        // Stable bookings: the website's booking engine. Reading is open; booking, paying for a package,
        // cancelling and reviewing need a signed-in customer and the `bookings` feature.
        Route::prefix('bookings')->name('bookings.')->controller(BookingController::class)->middleware(EnsureMobileFeature::class.':bookings')->group(function () {
            Route::get('search', 'search')->name('search');
            Route::get('offerings/{id}', 'offering')->whereNumber('id')->name('offering');
            Route::get('slots/{id}', 'slot')->whereNumber('id')->name('slot');
        });

        // Customer sign-in (phone + code, like the website's /account/login): a bearer token for `customer_api`.
        Route::middleware('throttle:api-codes')->group(function () {
            Route::post('auth/request', [CustomerAuthController::class, 'request'])->name('auth.request');
            Route::post('auth/verify', [CustomerAuthController::class, 'verify'])->name('auth.verify');
        });

        Route::middleware('auth:customer_api')->group(function () {
            Route::post('auth/logout', [CustomerAuthController::class, 'logout'])->name('auth.logout');
            Route::get('account', [AccountController::class, 'show'])->name('account.show');
            Route::post('account', [AccountController::class, 'update'])->middleware('throttle:api-account')->name('account.update');
            Route::delete('account', [AccountController::class, 'destroy'])->middleware('throttle:api-account')->name('account.destroy');
            Route::post('account/photo', [AccountController::class, 'photo'])->middleware('throttle:api-account')->name('account.photo');
            Route::delete('account/photo', [AccountController::class, 'deletePhoto'])->middleware('throttle:api-account')->name('account.photo.destroy');
            Route::post('account/web-session', WebSessionController::class)->middleware('throttle:api-account')->name('account.web-session');
            Route::get('account/bookings', [AccountBookingController::class, 'index'])->name('account.bookings.index');
            Route::get('account/bookings/{reference}', [AccountBookingController::class, 'show'])->name('account.bookings.show');
            Route::get('account/packages', [AccountPackageController::class, 'index'])->name('account.packages.index');
            Route::get('account/auctions', [AuctionController::class, 'account'])->name('account.auctions');

            Route::middleware([EnsureMobileFeature::class.':bookings', 'throttle:api-account'])->group(function () {
                Route::post('bookings/slots/{id}', [BookingController::class, 'store'])->whereNumber('id')->name('bookings.store');
                Route::post('account/bookings/{reference}/cancel', [AccountBookingController::class, 'cancel'])->name('account.bookings.cancel');
                Route::post('account/bookings/{reference}/review', [AccountBookingController::class, 'review'])->name('account.bookings.review');
                Route::post('packages/{id}/buy', [AccountPackageController::class, 'buy'])->whereNumber('id')->name('packages.buy');
            });
        });

        // Stable owners (the website's /stable panel, day to day): phone + code or email + password, then a
        // token with the `stable_owner` ability, good for these endpoints only (AppServiceProvider).
        Route::prefix('owner')->name('owner.')->group(function () {
            Route::middleware([EnsureMobileFeature::class.':stable_owner', 'throttle:api-codes'])->group(function () {
                Route::post('auth/request', [CustomerAuthController::class, 'request'])->name('auth.request');
                Route::post('auth/verify', [OwnerAuthController::class, 'verify'])->name('auth.verify');
                Route::post('auth/login', [OwnerAuthController::class, 'login'])->name('auth.login');
            });

            Route::middleware(['auth:owner_api', EnsureStableOwner::class])->group(function () {
                // signing out and booking alerts keep working while the feature is off
                Route::post('auth/logout', [OwnerAuthController::class, 'logout'])->name('auth.logout');
                Route::post('devices', [OwnerAuthController::class, 'device'])->middleware('throttle:api-owner')->name('devices.store');
            });

            Route::middleware(['auth:owner_api', EnsureStableOwner::class, EnsureMobileFeature::class.':stable_owner'])->group(function () {
                Route::get('me', [OwnerAuthController::class, 'me'])->name('me');
                Route::get('check-in/{reference}', [OwnerBookingController::class, 'lookup'])->middleware('throttle:api-owner')->name('check-in');

                Route::prefix('stables/{slug}')->name('stables.')->group(function () {
                    Route::get('/', [OwnerStableController::class, 'show'])->name('show');
                    Route::get('income', [OwnerStableController::class, 'income'])->name('income');
                    Route::get('bookings', [OwnerBookingController::class, 'index'])->name('bookings.index');
                    Route::get('bookings/{reference}', [OwnerBookingController::class, 'show'])->name('bookings.show');
                    Route::get('slots', [OwnerScheduleController::class, 'slots'])->name('slots.index');
                    Route::get('closures', [OwnerScheduleController::class, 'closures'])->name('closures.index');

                    Route::middleware('throttle:api-owner')->group(function () {
                        Route::post('bookings/{reference}/attended', [OwnerBookingController::class, 'attended'])->name('bookings.attended');
                        Route::post('bookings/{reference}/no-show', [OwnerBookingController::class, 'noShow'])->name('bookings.no-show');
                        Route::post('bookings/{reference}/cancel', [OwnerBookingController::class, 'cancel'])->name('bookings.cancel');
                        Route::post('slots/{id}/close', [OwnerScheduleController::class, 'close'])->whereNumber('id')->name('slots.close');
                        Route::post('slots/{id}/open', [OwnerScheduleController::class, 'open'])->whereNumber('id')->name('slots.open');
                        Route::post('closures', [OwnerScheduleController::class, 'storeClosure'])->name('closures.store');
                        Route::delete('closures/{id}', [OwnerScheduleController::class, 'destroyClosure'])->whereNumber('id')->name('closures.destroy');
                    });

                    // the stable's team (owners only)
                    Route::get('team', [OwnerTeamController::class, 'index'])->name('team.index');
                    Route::middleware('throttle:api-owner')->group(function () {
                        Route::post('team', [OwnerTeamController::class, 'store'])->name('team.store');
                        Route::post('team/{id}', [OwnerTeamController::class, 'update'])->whereNumber('id')->name('team.update');
                        Route::delete('team/{id}', [OwnerTeamController::class, 'destroy'])->whereNumber('id')->name('team.destroy');
                    });

                    // the stable's desk (POS): General Settings → Modules → POS, the stable's switch + the app feature
                    Route::prefix('pos')->name('pos.')->middleware(EnsureMobileFeature::class.':stable_pos')->group(function () {
                        Route::get('/', [OwnerPosController::class, 'show'])->name('show');
                        Route::get('quote', [OwnerPosController::class, 'quote'])->name('quote');
                        Route::get('customer', [OwnerPosController::class, 'customer'])->middleware('throttle:api-owner')->name('customer');
                        Route::get('sales', [OwnerPosController::class, 'sales'])->name('sales.index');
                        Route::middleware('throttle:api-owner')->group(function () {
                            Route::post('sales', [OwnerPosController::class, 'store'])->name('sales.store');
                            Route::post('sales/{number}/refund', [OwnerPosController::class, 'refund'])->name('sales.refund');
                        });
                    });

                    // the stable's own expenses: General Settings → Modules → Expenses + the app feature
                    Route::middleware(EnsureMobileFeature::class.':stable_expenses')->group(function () {
                        Route::get('expenses', [OwnerExpenseController::class, 'index'])->name('expenses.index');
                        Route::middleware('throttle:api-owner')->group(function () {
                            Route::post('expenses', [OwnerExpenseController::class, 'store'])->name('expenses.store');
                            Route::post('expenses/{id}', [OwnerExpenseController::class, 'update'])->whereNumber('id')->name('expenses.update');
                            Route::delete('expenses/{id}', [OwnerExpenseController::class, 'destroy'])->whereNumber('id')->name('expenses.destroy');
                        });
                    });
                });
            });
        });

        // Push notifications: any phone that allowed them (linked to the customer signed in on it), its list, opens.
        Route::middleware('throttle:api-views')->group(function () {
            Route::post('devices', [PushController::class, 'store'])->name('devices.store');
            Route::get('push/inbox', [PushController::class, 'inbox'])->name('push.inbox');
            Route::post('push/{campaign}/opened', [PushController::class, 'opened'])->whereNumber('campaign')->name('push.opened');
            Route::get('push/searches', [PushController::class, 'searches'])->name('push.searches.index');
            Route::post('push/searches', [PushController::class, 'saveSearch'])->name('push.searches.store');
            Route::delete('push/searches/{id}', [PushController::class, 'deleteSearch'])->whereNumber('id')->name('push.searches.destroy');
        });

        Route::post('views/{section}/{key}', [ViewController::class, 'store'])->middleware('throttle:api-views')->name('views.store');
        // Reporting a visitor post (App Store guideline 1.2), for an admin to look at.
        Route::post('reports', [ReportController::class, 'store'])->middleware('throttle:api-reports')->name('reports.store');

        // An unknown API path is a JSON 404 here, never the website's fallback (CMS redirects, HTML 404).
        Route::any('{path}', fn () => abort(404))->where('path', '.*')->name('not-found');
    });
