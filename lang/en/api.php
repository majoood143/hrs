<?php

// Messages of the mobile app's API (/api/v1). The app shows them as they are.
return [
    'errors' => [
        '401' => 'Please sign in to continue.',
        '403' => 'You cannot do this.',
        '404' => 'We could not find what you are looking for.',
        '419' => 'This page has expired. Please reload it and try again.',
        '429' => 'Too many attempts. Please wait a moment and try again.',
        '500' => 'The server could not answer right now. Please try again in a moment.',
    ],
    'verification' => [
        'invalid_phone' => 'Enter a valid phone number, with the country code if it is not Omani.',
        'throttled' => 'Please wait :seconds seconds before asking for another code.',
        'unavailable' => 'We cannot send codes right now. Please try again later.',
        'wrong' => 'That code is not right. Check it and try again.',
        'expired' => 'This code has expired or was tried too often. Ask for a new one.',
    ],
    'reports' => [
        'sent' => 'Thank you. We will look at this post within 24 hours.',
    ],
    'posting' => [
        'verification_required' => 'Confirm your phone number to post.',
        'limit' => 'You can publish up to :count posts a day from the app. Please try again tomorrow.',
    ],
    // push notifications about saved searches (the boards' "Tell me about new ones")
    'push' => [
        'new_horses' => 'New horse for sale',
        'new_tools' => 'New tool for sale',
        'new_transfers' => 'New on the transfer board',
        'new_farriers' => 'New farrier',
        'new_jockeys' => 'New jockey',
        'new_trainers' => 'New trainer',
        'new_stallions' => 'New stallion',
        'new_auctions' => 'New auction',
        'new_stables' => 'New stable',
        'new_clinics' => 'New clinic',
        'new_centers' => 'New center',
        'new_shops' => 'New shop',
        'new_events' => 'New event',
        'new_blog' => 'New on the blog',
        'new_videos' => 'New video',
        'route_arrow' => ' → ',
        'all_horses' => 'All horses for sale',
        'all_tools' => 'All tools for sale',
        'up_to' => 'up to :price',
        'search_limit' => 'You can keep up to :count saved searches. Remove one first.',
    ],

    'events' => [
        'install_required' => 'This app could not be identified. Update the app and try again.',
    ],

    'account' => [
        'signed_out' => 'You are signed out.',
        'deleted' => 'Your account was deleted.',
        'photo_invalid' => 'Choose a photo in JPG, PNG or WebP, up to 4 MB.',
        'delete_blocked' => 'You still have an upcoming booking or a package with sessions left. Cancel or use them first, or contact us to delete your account.',
    ],
    'owner' => [
        'not_owner' => 'This is for stable owners. Sign in with your stable account.',
        'not_allowed' => 'Your role in this stable\'s team does not allow this. Ask the stable\'s owner.',
        'no_account' => 'No stable account uses this number. Sign in with your email and password, or register your stable on the website.',
        'wrong_login' => 'The email or password is not right.',
        'throttled' => 'Too many tries. Please wait :seconds seconds.',
        'not_due' => 'This session has not come yet. Mark it on its day.',
        'slot_started' => 'This time has already started.',
        'reopened' => 'The days are open again.',
    ],
    'app' => [
        'update_optional' => 'A new version of the app is available, with the latest improvements.',
        'update_required' => 'This version of the app is no longer supported. Please update to continue.',
        'maintenance' => 'The app is being updated. Please try again shortly.',
        'feature_disabled' => 'This is not available in the app right now.',
        'announcement_button' => 'Open',
    ],
    // a place's distance from the person searching
    'distance' => [
        'km' => ':n km',
        'm' => ':n m',
    ],
];
