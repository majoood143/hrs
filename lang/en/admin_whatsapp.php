<?php

return [
    'tab' => 'WhatsApp',

    'sections' => [
        'groups' => 'WhatsApp groups',
        'groups_desc' => 'Public news can also go to WhatsApp groups: new posts and content (shops, stables, events…) once they are live, new YouTube videos and race results, without any admin link. The sending number must be in each group (and an admin of a group where only admins can post). Press "Load groups" to list its groups (it can take a minute), then pick a group and what it gets.',
        'alerts' => 'Admin alerts on WhatsApp',
        'alerts_desc' => 'Send a WhatsApp message to the admin numbers below whenever a visitor publishes a new post or an admin adds something new (a shop, a stable, an event…), with a link to it. Messages are in English and Arabic.',
        'recipients' => 'Admin numbers',
        'recipients_desc' => 'Every number here receives the alerts.',
        'codes' => 'Verification codes (OTP)',
        'codes_desc' => 'Every 6-digit phone code (stable owner sign-up and sign-in, customer sign-in on the website and in the app, posting from the app). With WhatsApp, the code goes from the number above, and by SMS whenever WhatsApp cannot send it. WhatsApp may restrict a number that messages many strangers: if that happens, choose SMS only.',
        'types' => 'What sends an alert',
    ],

    'fields' => [
        'group' => 'Group',
        'group_helper' => 'The groups of the sending number, as last loaded.',
        'group_placeholder' => 'Press "Load groups" first',
        'group_alerts' => 'Send to this group',
        'group_language' => 'Language',
        'group_language_both' => 'English and Arabic',
        'group_language_en' => 'English only',
        'group_language_ar' => 'Arabic only',
        'group_language_helper' => 'Race results always go in Arabic.',
        'add_group' => 'Add group',
        'group_option' => 'Group: :name',
        'enabled' => 'Send WhatsApp alerts',
        'instance' => 'Sending WhatsApp number (instance)',
        'instance_helper' => 'Connect a number under WhatsApp → Instances by scanning its QR code. Left empty, the first connected instance is used.',
        'instance_placeholder' => 'First connected instance',
        'recipient_name' => 'Name',
        'recipient_phone' => 'WhatsApp number',
        'recipient_phone_helper' => 'With country code; an 8-digit number is taken as Omani.',
        'add_recipient' => 'Add number',
        'codes' => 'Send codes by',
        'codes_whatsapp' => 'WhatsApp (SMS as the backup)',
        'codes_sms' => 'SMS only',
        'codes_helper' => 'Needs a connected instance and the Evolution API set up; otherwise codes go by SMS.',
        'test_phone' => 'Send the test to',
    ],

    'api' => [
        'configured' => 'Evolution API: set up (:url).',
        'missing' => 'Evolution API: not set up. Add EVOLUTION_URL and EVOLUTION_API_KEY to the server\'s .env.',
    ],

    'actions' => [
        'load_groups' => 'Load groups',
        'test' => 'Send a test message',
        'test_desc' => 'Uses the saved settings: save your changes first.',
    ],

    'notifications' => [
        'groups_loaded' => ':count groups loaded.',
        'groups_failed' => 'The groups could not be loaded.',
        'bad_phone' => 'That phone number is not valid.',
        'test_sent' => 'Test message sent.',
        'test_failed' => 'The test message could not be sent.',
    ],

    'health' => [
        'states' => [
            'ok' => 'Working',
            'off' => 'Not in use',
            'no_instance' => 'No number connected',
            'unreachable' => 'Not answering',
            'bad_key' => 'Key refused',
            'disconnected' => 'WhatsApp disconnected',
            'sending_fails' => 'Messages are failing',
        ],
        'advice' => [
            'ok' => '',
            'off' => 'WhatsApp alerts and codes are switched off, or Evolution is not set up.',
            'no_instance' => 'Create the instance under WhatsApp → Instances, or choose it in General Settings → WhatsApp.',
            'unreachable' => 'Check on the server that the Evolution container is running, and read its log.',
            'bad_key' => 'Check EVOLUTION_API_KEY in the website\'s .env.',
            'disconnected' => 'Open the instance and press Connect to scan the QR code again with the sending phone. If there is no Connect button, press Refresh first.',
            'sending_fails' => 'Restart the session, then send a test message.',
        ],
        'alert' => [
            'down_title' => 'WhatsApp has stopped working',
            'up_title' => 'WhatsApp is working again',
            'up_body' => 'Messages are being sent again.',
            'button' => 'Open Maintenance',
        ],
    ],
];
