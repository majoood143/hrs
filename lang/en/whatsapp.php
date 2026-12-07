<?php

// WhatsApp texts sent to the site's admins. Every message goes out in all site languages at
// once (App\Services\WhatsApp\BilingualMessage), so keep lang/ar/whatsapp.php in step.
return [
    'new_post' => [
        'heading' => '🆕 New post on :site',
        'heading_pending' => '⏳ New post on :site, waiting for your approval',
        'heading_content' => '🆕 New on :site',
        'type' => 'Section: :type',
        'contact' => '📞 Contact: :contact',
        'view' => '🔗 On the website: :link',
        'admin' => '🛠 In the admin: :link',
        'approve' => '✅ Approve it in the admin: :link',
    ],

    'new_stable' => [
        'heading' => '🐎 New stable registered on :site, waiting for approval',
        'place' => '📍 :city, :region',
        'owner' => '👤 Owner: :name (:phone)',
        'admin' => '🛠 Review and approve: :link',
    ],

    'refund_due' => [
        'heading' => '💸 Refund due on :site',
        'reason' => [
            'booking_cancelled' => 'A paid booking was cancelled.',
            'paid_after_cancel' => 'Money came in for an order that had already been cancelled.',
        ],
        'order' => '🧾 Order: :number',
        'booking' => '🐎 Booking :reference at :stable',
        'customer' => '👤 Customer: :name (:phone)',
        'amount' => '💰 To refund: :amount',
        'stable_account' => '🏦 Paid into the stable\'s own account: the refund is made from there.',
        'admin' => '🛠 Refund it, then record it in the admin: :link',
    ],

    'youtube' => [
        'heading' => '▶️ New on YouTube: :channel',
        'public_heading' => '🎬 New in the video library: :channel',
        'watch' => '▶️ Watch it on our website: :link',
        'kind' => 'Type: :kind',
        'live' => '🔴 Live now',
        'upcoming' => '📅 Live stream or premiere, scheduled',
        'upcoming_at' => '📅 Live stream or premiere, starts :time (Muscat time)',
        'not_embeddable' => '⚠️ The channel does not allow playing it on other sites, so it cannot play in the video library.',
        'more' => '…and :count more in the inbox.',
        'added' => '📚 Added to the video library and showing: :link',
        'public' => '🌐 On the website: :link',
        'added_hidden' => '📚 Added to the video library, hidden until you publish it: :link',
        'inbox' => '🛠 Add to the video library: :link',
    ],

    'race_result' => [
        'heading' => 'Race results: :race',
        'jockey' => 'Jockey: :name',
        'trainer' => 'Trainer: :name',
        'owner' => 'Owner: :name',
        'margin' => 'margin :value',
        'replay' => 'Replay: :link',
        'no_replay' => 'Replay: not on YouTube yet',
        'page' => 'Full results: :link',
        'video_heading' => 'The replay is on YouTube: :race',
    ],

    'booking_ticket' => [
        'confirmed' => '✅ Your booking at :stable is confirmed: :offering, :date :time, :riders. :payment. Your ticket is attached: show its QR code at the stable to check in. Details: :url',
        'reminder' => '⏰ See you tomorrow at :stable: :offering, :date :time. Your ticket is attached: show its QR code when you arrive.',
    ],

    'stable_sales_report' => "📊 Sales report for :stable\n:period\nBookings: :bookings\nCustomers paid: :collected\nYour share: :share\nStatement: :url",

    'auction_application' => [
        'heading' => '🐎 :site: a seller wants to put a horse in an auction',
        'horse' => 'Horse: :name (:gender)',
        'bloodline' => 'By :sire out of :dam',
        'reserve' => 'Lowest price they would accept: :amount',
        'seller' => 'Seller: :name, :phone',
        'admin' => 'Review it: :link',
    ],

    'auction_registration' => [
        'heading' => '🔔 :site: a bidder is waiting for approval',
        'auction' => 'Auction: :auction',
        'bidder' => 'Bidder :number: :name, :phone',
        'deposit_paid' => 'Deposit: paid',
        'no_deposit' => 'Deposit: none asked',
        'admin' => 'Approve or reject (Bidders tab): :link',
    ],

    'post_types' => [
        'transfer_post' => 'Transfer board',
        'horse_sale_post' => 'Horses for sale',
        'tool_sale_post' => 'Tools for sale',
        'farrier' => 'Farriers',
        'jockey' => 'Jockeys',
        'trainer' => 'Trainers',
        'stable' => 'Stables',
        'clinic' => 'Clinics',
        'center' => 'Centers',
        'shop' => 'Shops',
        'stallion' => 'Stallions',
        'auction' => 'Auctions',
        'event' => 'Events',
        'blog_post' => 'Blog posts',
        'library_video' => 'Video library',
        'stable_registration' => 'New stable registrations',
        'youtube_video' => 'New YouTube videos (watched channels)',
        'race_result' => 'Race results (sent automatically once published)',
        'booking_ticket' => 'Booking tickets to customers (PDF with the check-in QR code)',
        'stable_sales_report' => 'Sales reports to stable owners (set on each stable)',
        'refund_due' => 'Refunds due (a paid booking cancelled, or money in for a cancelled order)',
        'auction_messages' => 'Auction messages to bidders and sellers (approved, outbid, closing soon, won, invoice due, results)',
        'auction_application' => 'New seller applications for auctions',
        'auction_registration' => 'Auction bidders waiting for approval',
    ],

    'transfer_kinds' => [
        'offer' => 'Offering transport',
        'request' => 'Looking for transport',
    ],

    'fields' => [
        'name' => 'Name: :value',
        'kind' => 'Post: :value',
        'route' => 'From :from to :to',
        'date' => 'Date: :value',
        'capacity' => 'Capacity: :value',
        'category' => 'Category: :value',
        'city' => 'City: :value',
        'riding_types' => 'Riding types: :value',
        'disciplines' => 'Disciplines: :value',
        'price' => 'Price: :value',
        'negotiable' => '(negotiable)',
    ],

    'test' => '✅ WhatsApp test from :site: admin alerts are working.',
];
