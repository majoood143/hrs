<?php

namespace App\Services\WhatsApp;

use App\Filament\Resources\AuctionResource;
use App\Filament\Resources\CenterResource;
use App\Filament\Resources\ClinicResource;
use App\Filament\Resources\CmsPostResource;
use App\Filament\Resources\EventResource;
use App\Filament\Resources\FarrierResource;
use App\Filament\Resources\HorseSalePostResource;
use App\Filament\Resources\JockeyResource;
use App\Filament\Resources\ShopResource;
use App\Filament\Resources\StableResource;
use App\Filament\Resources\StallionResource;
use App\Filament\Resources\ToolSalePostResource;
use App\Filament\Resources\TrainerResource;
use App\Filament\Resources\TransferPostResource;
use App\Filament\Resources\VideoResource;
use App\Jobs\SendWhatsAppMessage;
use App\Models\Auction;
use App\Models\Center;
use App\Models\Clinic;
use App\Models\CmsPost;
use App\Models\Event;
use App\Models\Farrier;
use App\Models\HorseSalePost;
use App\Models\Jockey;
use App\Models\Shop;
use App\Models\SiteSetting;
use App\Models\Stable;
use App\Models\Stallion;
use App\Models\ToolSalePost;
use App\Models\Trainer;
use App\Models\TransferPost;
use App\Models\Video;
use App\Support\PhoneNumber;
use App\Support\WhatsAppSettings;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * The WhatsApp alert for a visitor's new post, or content an admin just put live: what kind of post,
 * a short summary, the poster's number, and links to the public page and the admin record. A post
 * waiting for approval (app posts while they are reviewed) says so and has no public link yet.
 */
final class NewPostAlert
{
    /** @var array<class-string<Model>, array{type: string, route: string, resource: class-string}> */
    private const POSTS = [
        TransferPost::class => ['type' => 'transfer_post', 'route' => 'transfer-board.show', 'resource' => TransferPostResource::class],
        HorseSalePost::class => ['type' => 'horse_sale_post', 'route' => 'horses-for-sale.show', 'resource' => HorseSalePostResource::class],
        ToolSalePost::class => ['type' => 'tool_sale_post', 'route' => 'tools-for-sale.show', 'resource' => ToolSalePostResource::class],
        Farrier::class => ['type' => 'farrier', 'route' => 'farriers.show', 'resource' => FarrierResource::class],
        Jockey::class => ['type' => 'jockey', 'route' => 'jockeys.show', 'resource' => JockeyResource::class],
        Trainer::class => ['type' => 'trainer', 'route' => 'trainers.show', 'resource' => TrainerResource::class],
    ];

    /** What only admins add. @var array<class-string<Model>, array{type: string, route: string, resource: class-string}> */
    private const CONTENT = [
        Stable::class => ['type' => 'stable', 'route' => 'stables.show', 'resource' => StableResource::class],
        Clinic::class => ['type' => 'clinic', 'route' => 'clinics.show', 'resource' => ClinicResource::class],
        Center::class => ['type' => 'center', 'route' => 'centers.show', 'resource' => CenterResource::class],
        Shop::class => ['type' => 'shop', 'route' => 'shops.show', 'resource' => ShopResource::class],
        Stallion::class => ['type' => 'stallion', 'route' => 'stallions.show', 'resource' => StallionResource::class],
        Auction::class => ['type' => 'auction', 'route' => 'auctions.show', 'resource' => AuctionResource::class],
        Event::class => ['type' => 'event', 'route' => 'events.index', 'resource' => EventResource::class],
        CmsPost::class => ['type' => 'blog_post', 'route' => 'blog.show', 'resource' => CmsPostResource::class],
        Video::class => ['type' => 'library_video', 'route' => 'video-library.show', 'resource' => VideoResource::class],
    ];

    public static function isVisitorPost(Model $post): bool
    {
        return isset(self::POSTS[$post::class]);
    }

    public static function enabledFor(Model $post): bool
    {
        $type = self::typeOf($post);

        return $type !== null && WhatsAppSettings::enabled() && WhatsAppSettings::alertEnabled($type);
    }

    /**
     * Queues one message per admin number and, once the post is live, per group that gets its type
     * (without the admin link).
     *
     * @param  bool  $admins  false = groups only
     */
    public static function send(Model $post, bool $admins = true): void
    {
        if (! self::enabledFor($post)) {
            return;
        }

        $type = self::typeOf($post);
        $recipients = $admins ? WhatsAppSettings::recipients() : [];
        // a post waiting for approval is not public yet
        $groups = $post->getAttribute('status') === 'pending' ? [] : WhatsAppSettings::groups($type);

        if ($recipients === [] && $groups === []) {
            return;
        }

        try {
            $message = self::message($post);
            $public = $groups === [] ? null : self::message($post, public: true);
        } catch (Throwable $e) {
            // the post is saved either way: an alert we can't build must not fail it
            report($e);

            return;
        }

        foreach ($recipients as $phone) {
            SendWhatsAppMessage::dispatch($phone, $message, 'new_'.$type)->afterCommit();
        }

        foreach ($groups as $group) {
            SendWhatsAppMessage::dispatch($group, $public, 'new_'.$type)->afterCommit();
        }
    }

    /** @return array{type: string, route: string, resource: class-string}|null */
    private static function kind(Model $post): ?array
    {
        return self::POSTS[$post::class] ?? self::CONTENT[$post::class] ?? null;
    }

    /** The alert type (a WhatsAppSettings::ALERTS key), or null for a model that has no alert. */
    public static function typeOf(Model $post): ?string
    {
        return self::kind($post)['type'] ?? null;
    }

    public static function publicUrl(Model $post): string
    {
        // events have no page of their own
        return route(self::kind($post)['route'], $post instanceof Event ? [] : ($post->getAttribute('slug') ?? $post->getKey()));
    }

    public static function adminUrl(Model $post): string
    {
        $resource = self::kind($post)['resource'];

        return $resource::getUrl($resource::hasPage('view') ? 'view' : 'edit', ['record' => $post], panel: 'admin');
    }

    /** @param  bool  $public  for a WhatsApp group: no admin link (only live posts go to groups) */
    public static function message(Model $post, bool $public = false): string
    {
        $type = self::typeOf($post);
        $pending = $post->getAttribute('status') === 'pending';
        $publicUrl = $pending ? null : self::publicUrl($post);
        $adminUrl = self::adminUrl($post);
        $contact = $post->getAttribute('contact_number') ?? $post->getAttribute('phone');
        $phone = PhoneNumber::normalize($contact);
        $heading = match (true) {
            $pending => 'heading_pending',
            self::isVisitorPost($post) => 'heading',
            default => 'heading_content',
        };

        return BilingualMessage::make(fn () => implode("\n", array_filter([
            __('whatsapp.new_post.'.$heading, ['site' => SiteSetting::siteName()]),
            __('whatsapp.new_post.type', ['type' => __('whatsapp.post_types.'.$type)]),
            '',
            ...self::summary($post),
            filled($contact) ? __('whatsapp.new_post.contact', ['contact' => $contact]).($phone ? ' (wa.me/'.$phone.')' : '') : null,
            '',
            $publicUrl ? __('whatsapp.new_post.view', ['link' => $publicUrl]) : null,
            $public ? null : __($pending ? 'whatsapp.new_post.approve' : 'whatsapp.new_post.admin', ['link' => $adminUrl]),
        ], fn ($line) => $line !== null)));
    }

    /** @return array<int, string> the lines that describe the post, in the current locale */
    private static function summary(Model $post): array
    {
        return match (true) {
            $post instanceof TransferPost => array_filter([
                __('whatsapp.fields.kind', ['value' => __('whatsapp.transfer_kinds.'.$post->type)]),
                __('whatsapp.fields.route', ['from' => $post->fromCity?->name, 'to' => $post->toCity?->name]),
                __('whatsapp.fields.date', ['value' => $post->transfer_date?->format('Y-m-d')]),
                __('whatsapp.fields.capacity', ['value' => $post->capacity]),
                $post->price !== null ? self::price($post->price) : null,
            ]),
            $post instanceof HorseSalePost => [
                __('whatsapp.fields.name', ['value' => $post->name]),
                self::price($post->price, $post->price_negotiable),
            ],
            $post instanceof ToolSalePost => [
                __('whatsapp.fields.name', ['value' => $post->name]),
                __('whatsapp.fields.category', ['value' => $post->category_label]),
                self::price($post->price, $post->price_negotiable),
            ],
            $post instanceof Farrier => array_filter([
                __('whatsapp.fields.name', ['value' => $post->name]),
                $post->price !== null ? self::price($post->price) : null,
            ]),
            $post instanceof Jockey => [
                __('whatsapp.fields.name', ['value' => $post->name]),
                __('whatsapp.fields.riding_types', ['value' => collect($post->types)->map(fn (string $type) => Jockey::typeOptions()[$type] ?? $type)->join(app()->getLocale() === 'ar' ? '، ' : ', ')]),
            ],
            $post instanceof Trainer => [
                __('whatsapp.fields.name', ['value' => $post->name]),
                __('whatsapp.fields.disciplines', ['value' => collect($post->types)->map(fn (string $type) => Trainer::typeOptions()[$type] ?? $type)->join(app()->getLocale() === 'ar' ? '، ' : ', ')]),
            ],
            $post instanceof Auction, $post instanceof Event => array_filter([
                __('whatsapp.fields.name', ['value' => $post->title]),
                ($date = $post instanceof Event ? $post->date : $post->bidding_starts_at) ? __('whatsapp.fields.date', ['value' => $date->format('Y-m-d')]) : null,
            ]),
            $post instanceof CmsPost, $post instanceof Video => [__('whatsapp.fields.name', ['value' => $post->title])],
            default => array_filter([
                __('whatsapp.fields.name', ['value' => $post->name]),
                $post->city ? __('whatsapp.fields.city', ['value' => $post->city->name]) : null,
            ]),
        };
    }

    private static function price(mixed $amount, bool $negotiable = false): string
    {
        return __('whatsapp.fields.price', ['value' => SiteSetting::formatCurrency($amount ?? 0)])
            .($negotiable ? ' '.__('whatsapp.fields.negotiable') : '');
    }
}
