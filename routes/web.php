<?php

use App\Http\Controllers\Admin\LogDownloadController;
use App\Http\Controllers\Site\AccountAuctionController;
use App\Http\Controllers\Site\AccountAuthController;
use App\Http\Controllers\Site\AccountOrderController;
use App\Http\Controllers\Site\AccountPackageController;
use App\Http\Controllers\Site\AdClickController;
use App\Http\Controllers\Site\AppLinksController;
use App\Http\Controllers\Site\AppSignInController;
use App\Http\Controllers\Site\AuctionApplicationController;
use App\Http\Controllers\Site\AuctionController;
use App\Http\Controllers\Site\BookingTicketController;
use App\Http\Controllers\Site\CenterController;
use App\Http\Controllers\Site\ClinicController;
use App\Http\Controllers\Site\EventController;
use App\Http\Controllers\Site\FarrierController;
use App\Http\Controllers\Site\GameController;
use App\Http\Controllers\Site\HorseForSaleController;
use App\Http\Controllers\Site\JockeyController;
use App\Http\Controllers\Site\OrderController;
use App\Http\Controllers\Site\OrderDocumentController;
use App\Http\Controllers\Site\PageController;
use App\Http\Controllers\Site\PaymentController;
use App\Http\Controllers\Site\PostController;
use App\Http\Controllers\Site\RacingCalendarController;
use App\Http\Controllers\Site\RacingController;
use App\Http\Controllers\Site\RacingHandicapController;
use App\Http\Controllers\Site\RacingPdfController;
use App\Http\Controllers\Site\RacingRaceController;
use App\Http\Controllers\Site\RacingStatisticsController;
use App\Http\Controllers\Site\RacingWidgetController;
use App\Http\Controllers\Site\ShopController;
use App\Http\Controllers\Site\SilksController;
use App\Http\Controllers\Site\StableBookingController;
use App\Http\Controllers\Site\StableController;
use App\Http\Controllers\Site\StallionController;
use App\Http\Controllers\Site\ToolSaleController;
use App\Http\Controllers\Site\TrainerController;
use App\Http\Controllers\Site\TransferBoardController;
use App\Http\Controllers\Site\VideoLibraryController;
use App\Models\CmsPage;
use App\Models\CmsRedirect;
use Illuminate\Support\Facades\Route;

Route::get('/', [PageController::class, 'home'])->name('home');

// Admin → Maintenance → Log viewer: a signed link made by the page.
Route::get('/admin-logs/{file}', LogDownloadController::class)
    ->middleware(['auth', 'signed'])
    ->where('file', '[A-Za-z0-9._-]+\\.log')
    ->name('admin.logs.download');

// Website links that open the Muhra app (universal links / App Links): see Support\MobileApp\AppLinks.
Route::get('/.well-known/apple-app-site-association', [AppLinksController::class, 'apple'])->name('app-links.apple');
Route::get('/.well-known/assetlinks.json', [AppLinksController::class, 'android'])->name('app-links.android');

Route::get('/blog', [PostController::class, 'index'])->name('blog.index');
Route::get('/blog/category/{slug}', [PostController::class, 'category'])->name('blog.category');
Route::get('/blog/tag/{slug}', [PostController::class, 'tag'])->name('blog.tag');
Route::get('/blog/{slug}', [PostController::class, 'show'])->name('blog.show');

// the old Filament board (removed 2026-11-12) lived here: old links and bookmarks land on the board
Route::permanentRedirect('/transportation/{any?}', '/transfer-board')->where('any', '.*');
Route::get('/transfer-board', [TransferBoardController::class, 'index'])->name('transfer-board.index');
Route::get('/transfer-board/post', [TransferBoardController::class, 'create'])->name('transfer-board.create');
Route::post('/transfer-board/post', [TransferBoardController::class, 'store'])->middleware('throttle:10,1')->name('transfer-board.store');
Route::get('/transfer-board/captcha', [TransferBoardController::class, 'captcha'])->name('transfer-board.captcha');
Route::get('/transfer-board/{transferPost}', [TransferBoardController::class, 'show'])->name('transfer-board.show');

Route::get('/horses-for-sale', [HorseForSaleController::class, 'index'])->name('horses-for-sale.index');
Route::get('/horses-for-sale/post', [HorseForSaleController::class, 'create'])->name('horses-for-sale.create');
Route::post('/horses-for-sale/post', [HorseForSaleController::class, 'store'])->middleware('throttle:10,1')->name('horses-for-sale.store');
Route::get('/horses-for-sale/captcha', [HorseForSaleController::class, 'captcha'])->name('horses-for-sale.captcha');
Route::get('/horses-for-sale/{horseSalePost}', [HorseForSaleController::class, 'show'])->name('horses-for-sale.show');

Route::get('/stables', [StableController::class, 'index'])->name('stables.index');
Route::get('/stables/{slug}', [StableController::class, 'show'])->name('stables.show');
Route::post('/stables/{slug}/report', [StableController::class, 'report'])->middleware('throttle:10,1')->name('stables.report');

Route::get('/clinics', [ClinicController::class, 'index'])->name('clinics.index');
Route::get('/clinics/{slug}', [ClinicController::class, 'show'])->name('clinics.show');

Route::get('/centers', [CenterController::class, 'index'])->name('centers.index');
Route::get('/centers/{slug}', [CenterController::class, 'show'])->name('centers.show');

Route::get('/shops', [ShopController::class, 'index'])->name('shops.index');
Route::get('/shops/{slug}', [ShopController::class, 'show'])->name('shops.show');

Route::get('/farriers', [FarrierController::class, 'index'])->name('farriers.index');
Route::get('/farriers/post', [FarrierController::class, 'create'])->name('farriers.create');
Route::post('/farriers/post', [FarrierController::class, 'store'])->middleware('throttle:10,1')->name('farriers.store');
Route::get('/farriers/captcha', [FarrierController::class, 'captcha'])->name('farriers.captcha');
Route::get('/farriers/{farrier}', [FarrierController::class, 'show'])->name('farriers.show');

Route::get('/jockeys', [JockeyController::class, 'index'])->name('jockeys.index');
Route::get('/jockeys/post', [JockeyController::class, 'create'])->name('jockeys.create');
Route::post('/jockeys/post', [JockeyController::class, 'store'])->middleware('throttle:10,1')->name('jockeys.store');
Route::get('/jockeys/{jockey}', [JockeyController::class, 'show'])->whereNumber('jockey')->name('jockeys.show');
Route::get('/trainers', [TrainerController::class, 'index'])->name('trainers.index');
Route::get('/trainers/post', [TrainerController::class, 'create'])->name('trainers.create');
Route::post('/trainers/post', [TrainerController::class, 'store'])->middleware('throttle:10,1')->name('trainers.store');
Route::get('/trainers/{trainer}', [TrainerController::class, 'show'])->whereNumber('trainer')->name('trainers.show');

Route::get('/stallions', [StallionController::class, 'index'])->name('stallions.index');
Route::get('/stallions/{stallion}', [StallionController::class, 'show'])->whereNumber('stallion')->name('stallions.show');

// Online horse auctions (docs/horse-auctions-plan.md). Lots are addressed by their lot number.
Route::prefix('auctions')->name('auctions.')->group(function () {
    Route::get('/', [AuctionController::class, 'index'])->name('index');
    // before {auction}: "sell" is not an auction (AuctionResource refuses it as a slug)
    Route::middleware('auth:customer')->group(function () {
        Route::get('sell', [AuctionApplicationController::class, 'create'])->name('sell');
        Route::post('sell', [AuctionApplicationController::class, 'store'])->middleware('throttle:5,1')->name('sell.store');
    });
    Route::get('{auction}', [AuctionController::class, 'show'])->name('show');
    Route::get('{auction}/state', [AuctionController::class, 'lotsState'])->middleware('throttle:60,1')->name('state');
    Route::get('{auction}/lots/{lot}', [AuctionController::class, 'lot'])->whereNumber('lot')->name('lot');
    Route::get('{auction}/lots/{lot}/state', [AuctionController::class, 'state'])->whereNumber('lot')->middleware('throttle:120,1')->name('lot.state');

    Route::middleware('auth:customer')->group(function () {
        Route::get('{auction}/register', [AuctionController::class, 'registerForm'])->name('register');
        Route::post('{auction}/register', [AuctionController::class, 'register'])->middleware('throttle:10,1')->name('register.store');
        Route::post('{auction}/lots/{lot}/bids', [AuctionController::class, 'bid'])->whereNumber('lot')->middleware('throttle:30,1')->name('bid');
        Route::post('{auction}/lots/{lot}/watch', [AuctionController::class, 'watch'])->whereNumber('lot')->middleware('throttle:30,1')->name('watch');
        Route::get('{auction}/lots/{lot}/documents/{index}', [AuctionController::class, 'document'])->whereNumber(['lot', 'index'])->middleware('throttle:30,1')->name('document');
    });
});

Route::get('/tools-for-sale', [ToolSaleController::class, 'index'])->name('tools-for-sale.index');
Route::get('/tools-for-sale/post', [ToolSaleController::class, 'create'])->name('tools-for-sale.create');
Route::post('/tools-for-sale/post', [ToolSaleController::class, 'store'])->middleware('throttle:10,1')->name('tools-for-sale.store');
Route::get('/tools-for-sale/captcha', [ToolSaleController::class, 'captcha'])->name('tools-for-sale.captcha');
Route::get('/tools-for-sale/{toolSalePost}', [ToolSaleController::class, 'show'])->name('tools-for-sale.show');

Route::get('/events', [EventController::class, 'index'])->name('events.index');
Route::post('/events/{event}/view', [EventController::class, 'recordView'])->middleware('throttle:60,1')->name('events.view');

Route::get('/video-library', [VideoLibraryController::class, 'index'])->name('video-library.index');
Route::get('/video-library/watch/{slug}', [VideoLibraryController::class, 'show'])->name('video-library.show');
Route::get('/video-library/{slug}', [VideoLibraryController::class, 'folder'])->name('video-library.folder');

// every uncached search or id is a request to the racing club's site: limited like the app's (api-racing-search)
Route::get('/racing/search', [RacingController::class, 'search'])->middleware('throttle:30,1')->name('racing.search');
Route::get('/racing/image', [RacingController::class, 'image'])->middleware('throttle:300,1')->name('racing.image');
Route::get('/racing/calendar', [RacingCalendarController::class, 'index'])->middleware('throttle:120,1')->name('racing.calendar');
Route::get('/racing/widget', RacingWidgetController::class)->middleware('throttle:120,1')->name('racing.widget');
// the silks designer block's drawing as a file (two segments, so no clash with the /{slug} CMS route)
Route::get('/silks/image', [SilksController::class, 'image'])->middleware('throttle:120,1')->name('silks.image');
Route::post('/silks/pdf', [SilksController::class, 'pdf'])->middleware('throttle:20,1')->name('silks.pdf');
Route::get('/racing/calendar/{date}', [RacingCalendarController::class, 'day'])->where('date', '\d{4}-\d{2}-\d{2}')->middleware('throttle:120,1')->name('racing.calendar.day');
Route::get('/racing/handicap-ratings', [RacingHandicapController::class, 'index'])->middleware('throttle:120,1')->name('racing.handicap');
Route::get('/racing/statistics', [RacingStatisticsController::class, 'index'])->middleware('throttle:120,1')->name('racing.statistics');
Route::get('/racing/{entity}/{id}/pdf', [RacingPdfController::class, 'profile'])
    ->whereIn('entity', ['horse', 'owner', 'jockey', 'trainer'])
    ->whereNumber('id')
    ->middleware('throttle:30,1')
    ->name('racing.profile.pdf');
Route::get('/racing/{page}/{race}/pdf', [RacingPdfController::class, 'race'])
    ->whereIn('page', ['results', 'entries', 'card', 'form-guide'])
    ->where('race', '[0-9]{1,10}')
    ->middleware('throttle:30,1')
    ->name('racing.meeting.pdf');
Route::get('/racing/race/{race}', [RacingRaceController::class, 'race'])->where('race', '[0-9]{1,10}')->middleware('throttle:120,1')->name('racing.race');
// its own throttle bucket: the runners' silks on the same page count towards the shared one
Route::get('/racing/history/{race}/{horse}', [RacingRaceController::class, 'history'])
    ->where(['race' => '[0-9]{1,10}', 'horse' => '[0-9]{1,10}'])
    ->middleware('throttle:120,1,racing-history')
    ->name('racing.history');
Route::get('/racing/{page}/{race?}', [RacingRaceController::class, 'show'])
    ->whereIn('page', ['results', 'entries', 'card', 'form-guide'])
    ->where('race', '[0-9]{1,10}')
    ->middleware('throttle:120,1')
    ->name('racing.meeting');
Route::get('/racing/{entity}/{id}', [RacingController::class, 'profile'])
    ->whereIn('entity', ['horse', 'owner', 'jockey', 'trainer'])
    ->whereNumber('id')
    ->middleware('throttle:120,1')
    ->name('racing.profile');

// Paying for a service order. Every path here has at least two segments, so none can be
// shadowed by the /{slug} CMS page route below.
Route::get('/pay/{order}', [PaymentController::class, 'show'])->middleware('throttle:60,1')->name('payment.start');
Route::post('/pay/{order}', [PaymentController::class, 'begin'])->middleware('throttle:20,1')->name('payment.begin');
Route::get('/pay/{order}/status', [PaymentController::class, 'status'])->middleware('throttle:60,1')->name('payment.status');

// Browser returns ask the gateway each time: limited like /pay (the server-to-server callbacks are not).
Route::prefix('payment')->name('payment.')->group(function () {
    Route::get('thawani/return', [PaymentController::class, 'thawaniReturn'])->middleware('throttle:60,1')->name('thawani.return');
    Route::get('thawani/cancel', [PaymentController::class, 'thawaniCancel'])->middleware('throttle:60,1')->name('thawani.cancel');
    // Server-to-server callbacks below are excluded from CSRF in bootstrap/app.php.
    Route::post('thawani/webhook', [PaymentController::class, 'thawaniWebhook'])->name('thawani.webhook');
    Route::get('ompay/return', [PaymentController::class, 'ompayReturn'])->middleware('throttle:60,1')->name('ompay.return');
    Route::post('nbo/callback', [PaymentController::class, 'nboCallback'])->name('nbo.callback');
    Route::post('ccavenue/callback', [PaymentController::class, 'ccavenueCallback'])->name('ccavenue.callback');
    Route::get('demo/{order}', [PaymentController::class, 'demo'])->name('demo');
    Route::post('demo/{order}', [PaymentController::class, 'demoDecide'])->name('demo.decide');
});

// Stable bookings: search open slots, pick a time on a service's page, book. Every path has two or
// more segments, so none is shadowed by the /{slug} CMS page route below (and "bookings" stays
// usable as a CMS slug for a landing page).
Route::prefix('bookings')->name('bookings.')->group(function () {
    Route::get('ticket/{reference}', [BookingTicketController::class, 'download'])->middleware(['signed', 'throttle:30,1'])->name('ticket');
    Route::get('receipt/{reference}', [BookingTicketController::class, 'receipt'])->middleware(['signed', 'throttle:30,1'])->name('receipt');
    Route::get('search', [StableBookingController::class, 'search'])->middleware('throttle:120,1')->name('search');
    // booking needs the phone sign-in (as in the app): a typed number would let anyone fill a stable and text strangers
    Route::get('slots/{slot}', [StableBookingController::class, 'create'])->whereNumber('slot')->middleware('auth:customer')->name('create');
    Route::post('slots/{slot}', [StableBookingController::class, 'store'])->whereNumber('slot')->middleware(['auth:customer', 'throttle:10,1'])->name('store');
    Route::get('{stable}/{offering}', [StableBookingController::class, 'offering'])->whereNumber('offering')->name('offering');
});

// A booking ticket's QR code: the stable's staff land on its check-in, anyone else on a plain page.
Route::get('/check-in/{reference}', [BookingTicketController::class, 'checkIn'])->middleware('throttle:60,1')->name('bookings.check-in');

// Customers sign in with their phone and an SMS code. There is deliberately no single-segment
// /account route: the /{slug} CMS page route below would compete with it, so every path has two segments.
Route::prefix('account')->name('account.')->group(function () {
    Route::get('login', [AccountAuthController::class, 'login'])->name('login');
    Route::post('login', [AccountAuthController::class, 'send'])->middleware('throttle:10,1')->name('send');
    Route::get('verify', [AccountAuthController::class, 'verifyForm'])->name('verify');
    Route::post('verify', [AccountAuthController::class, 'verify'])->middleware('throttle:10,1')->name('verify.check');
    Route::post('verify/resend', [AccountAuthController::class, 'resend'])->middleware('throttle:10,1')->name('resend');
    // the app's WebView signing in as the app's customer (a one-time link from POST api/v1/account/web-session)
    Route::get('app-sign-in/{token}', AppSignInController::class)->middleware('throttle:30,1')->name('app-sign-in');

    Route::middleware('auth:customer')->group(function () {
        Route::post('logout', [AccountAuthController::class, 'logout'])->name('logout');
        Route::get('orders', [AccountOrderController::class, 'index'])->name('orders');
        Route::get('orders/{order}', [AccountOrderController::class, 'show'])->name('orders.show');
        Route::get('orders/{order}/receipt', [AccountOrderController::class, 'receipt'])->middleware('throttle:30,1')->name('orders.receipt');
        Route::get('orders/{order}/details', [AccountOrderController::class, 'details'])->middleware('throttle:30,1')->name('orders.details');
        Route::post('orders/{order}/cancel-booking', [AccountOrderController::class, 'cancelBooking'])->middleware('throttle:10,1')->name('orders.cancel-booking');
        Route::post('orders/{order}/review', [AccountOrderController::class, 'review'])->middleware('throttle:10,1')->name('orders.review');
        Route::get('packages', [AccountPackageController::class, 'index'])->name('packages');
        Route::get('auctions', [AccountAuctionController::class, 'index'])->name('auctions');
        Route::get('packages/buy/{package}', [AccountPackageController::class, 'buy'])->whereNumber('package')->name('packages.buy');
        Route::post('packages/buy/{package}', [AccountPackageController::class, 'purchase'])->whereNumber('package')->middleware('throttle:10,1')->name('packages.purchase');
        Route::get('orders/{order}/documents/{document}', [OrderDocumentController::class, 'customer'])->middleware('throttle:30,1')->whereNumber('document')->name('orders.document');
    });
});

// Game campaigns (admin → Games): the horse racing game (public/games/horse-racing) calls these for a
// campaign on the website session. Players are signed-in customers; "Play" signs them in first.
// the commentator's recorded clips (admin → Games → Commentator sounds), for every race, campaign or not
Route::get('game-sounds', [GameController::class, 'sounds'])->middleware('throttle:60,1')->name('games.sounds');

Route::prefix('play/{campaign:slug}')->name('games.')->group(function () {
    Route::get('/', [GameController::class, 'play'])->middleware('auth:customer')->name('play');
    Route::get('config', [GameController::class, 'config'])->middleware('throttle:60,1')->name('config');
    Route::get('leaderboard', [GameController::class, 'leaderboard'])->middleware('throttle:60,1')->name('leaderboard');
    Route::middleware(['auth:customer', 'throttle:games'])->group(function () {
        Route::post('attempts', [GameController::class, 'start'])->name('start');
        Route::post('attempts/{attempt}/finish', [GameController::class, 'finish'])->name('finish');
    });
});

// An admin's link to a result document (signed, and only for people who may see orders).
Route::get('/order-documents/{document}', [OrderDocumentController::class, 'admin'])->whereNumber('document')->middleware('signed')->name('orders.documents.admin');

Route::get('/orders/{order}', [OrderController::class, 'show'])->middleware('throttle:60,1')->name('orders.show');

// clicks are counted (ads are sold): a visitor's repeat clicks are capped so a bot cannot inflate them
Route::get('/promo/{ad}/go', [AdClickController::class, 'redirect'])->middleware('throttle:30,1')->name('promo.click');

// `[^/]+` (not `.*`) keeps this to a single path segment: `.*` also matches `/`, so it was
// swallowing every two-or-more-segment path (e.g. /docs/api) that isn't defined above it in
// this file, before packages that register their own routes later (in a booted() callback,
// like dedoc/scramble's /docs/api) ever got a chance to match.
Route::get('/{slug}', [PageController::class, 'show'])
    ->where('slug', '^(?!'.implode('|', [...CmsPage::RESERVED, ...CmsPage::SECTIONS]).')[^/]+$')
    ->name('page.show');

Route::fallback(function () {
    $path = ltrim(request()->path(), '/');

    $redirect = CmsRedirect::query()->where('from_path', $path)->first();

    if ($redirect) {
        $redirect->increment('hits');

        return redirect($redirect->to_path, $redirect->status_code);
    }

    abort(404);
});
