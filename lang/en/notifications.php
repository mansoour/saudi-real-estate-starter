<?php

// Member notifications (bell, notifications page, emails, preferences). Exported to client apps.
return [
    'checkout_reminder_offer' => 'Use code :code for :percent% off.',
    'title' => 'Notifications',
    'empty' => 'You have no notifications yet.',
    'see_all' => 'See all notifications',
    'mark_all_read' => 'Mark all as read',
    'unread' => 'Unread',
    'bell' => [
        'label' => 'Notifications, :count unread|Notifications, :count unread',
    ],
    'staff_alert_logged' => 'Staff alert sent (:type).',
    'types' => [
        'new_login' => [
            'title' => 'New sign-in to your account',
            'body' => ':device, from :ip at :time. If this was not you, change your password now.',
        ],
        'welcome' => [
            'title' => 'Welcome to :brand',
            'body' => 'Start here: answer a few questions and see the steps that fit you.',
        ],
        'partner_status' => [
            'title' => 'Your partner application: :status',
            'body' => ':message',
        ],
        'partner_commission' => [
            'title' => 'You earned :amount',
            'body' => 'A payment was made with your code :code.',
        ],
        'partner_payout' => [
            'title' => 'Payout sent: :amount',
            'body' => 'Transfer reference :reference. See your partner page for details.',
        ],
        'staff_partner_application' => [
            'title' => ':name applied to the partner program',
            'body' => 'Review the application.',
        ],
        'team_message' => [
            'title' => ':subject',
            'body' => ':message',
        ],
        'staff_partner_payout_request' => [
            'title' => ':name asked for a transfer',
            'body' => ':amount is ready to transfer.',
        ],
        'staff_support_message' => [
            'title' => 'New support message from :name',
            'body' => 'Topic: :topic.',
        ],
        'staff_new_member' => [
            'title' => 'New member: :name',
            'body' => ':email · signed up with :method.',
        ],
        'review_approved' => [
            'title' => 'Your review is now public',
            'body' => 'Thank you for sharing your experience with :brand.',
        ],
        'staff_new_review' => [
            'title' => 'New review from :name (:rating out of 5)',
            'body' => 'Waiting for approval.',
        ],
        'staff_chat_message' => [
            'title' => 'New message from :name on :channel',
            'body' => '«:message»',
        ],
        'staff_knowledge_review' => [
            'title' => 'A question needs review: «:question»',
            'body' => ':question_status. Verify or correct its answer.',
        ],
        'staff_ai_question' => [
            'title' => 'New question on :channel',
            'body' => '«:question»',
        ],
        'staff_ai_task' => [
            'title' => 'AI task done: :feature',
            'body' => ':model · :tokens tokens · $:cost · :name',
        ],
        'staff_post_published' => [
            'title' => 'Published: :post',
            'body' => 'On the blog now.',
        ],
        'staff_chat_started' => [
            'title' => 'New conversation on :channel',
            'body' => ':name',
        ],
        'staff_chat_linked' => [
            'title' => ':name linked :channel',
            'body' => 'As :contact.',
        ],
        'staff_daily_report' => [
            'title' => 'Daily report: :date',
            'body' => 'Visits: :visits (:visitors visitors, :views pages)
New members: :members
Requests: :requests
Payments confirmed: :payments (:amount)
AI: :ai_calls tasks, $:ai_cost',
        ],
        'staff_blog_comment' => [
            'title' => 'New comment by :name on “:post”',
            'body' => ':excerpt',
        ],
        'staff_email_failed' => [
            'title' => 'Email to :email: :email_status',
            'body' => 'An email could not be delivered. Check the address and the email log.',
        ],
        'staff_health_failing' => [
            'title' => ':count system check failing|:count system checks failing',
            'body' => ':checks',
        ],
        'announcement' => [
            'title' => 'Announcement',
        ],
        'follow_up_onboarding' => [
            'title' => 'Finish getting started',
            'body' => 'A few quick questions, and :brand shows the steps and the plan that fit you.',
        ],
        'follow_up_inactive' => [
            'title' => 'Everything is where you left it',
            'body' => 'Your tasks, plan and settings are waiting. Sign in to pick up where you left off.',
        ],
        'staff_property_request' => [
            'title' => 'New request :reference: :request_kind',
            'body' => 'From :name. :property',
        ],
        'staff_ad_licences' => [
            'title' => 'Advertising licences to renew: :count',
            'body' => 'Ended: :expired. The others end soon. Renew them or take the listings down.',
        ],
        'staff_request_receipt' => [
            'title' => 'Transfer receipt for request :reference',
            'body' => 'From :name: :amount into :account. Confirm it or ask for another.',
        ],
        'staff_request_paid' => [
            'title' => 'Request :reference was paid online',
            'body' => 'From :name: :amount with :provider.',
        ],
    ],
    'security' => [
        'password_changed' => [
            'title' => 'Your password was changed',
            'body' => 'If you did not do this, reset your password now and contact support.',
        ],
        'two_factor_enabled' => [
            'title' => 'Two-factor sign-in was turned on',
            'body' => 'Your account now asks for a code from your authenticator app when you sign in.',
        ],
        'two_factor_disabled' => [
            'title' => 'Two-factor sign-in was turned off',
            'body' => 'If you did not do this, change your password and turn it back on from Account settings.',
        ],
        'account_locked' => [
            'title' => 'Your account was locked',
            'body' => 'After several wrong passwords, sign-in is locked for :minutes minutes. If this was not you, change your password.',
        ],
        'changed' => [
            'title' => 'Your account security changed',
            'body' => 'Review your Account settings.',
        ],
        'email_changed' => [
            'title' => 'Your account email changed',
            'body' => 'Your account email is now :email. If this was not you, contact us right away.',
        ],
        'phone_changed' => [
            'title' => 'Your account phone changed',
            'body' => 'Your phone number is now :phone and is the one you sign in with. If this was not you, contact us right away.',
        ],
    ],
    'mail' => [
        'greeting' => 'Hello :name,',
        'open' => 'Open',
        'manage' => 'Choose which emails you receive in your account settings: :url',
    ],
    'telegram' => [
        'title' => 'Telegram',
        'intro' => 'Get your notifications on Telegram and check your account, tasks and plan from the :brand bot.',
        'how' => 'Opens the :brand bot in Telegram with a one-time link (valid ten minutes). Press Start there to connect.',
        'connect' => 'Connect Telegram',
        'linked_as' => 'Connected as :name.',
        'stopped' => 'You stopped the bot in Telegram: open it and press Start to get notifications again.',
        'open_bot' => 'Open the bot',
        'unlink' => 'Disconnect',
        'unlink_confirm' => 'Disconnect Telegram? You will no longer get notifications there.',
        'unlinked' => 'Telegram disconnected.',
    ],
    'whatsapp' => [
        'title' => 'WhatsApp',
        'intro' => 'Ask :brand on WhatsApp and get answers about your own account and tasks.',
        'how' => 'Get a one-time code and send it to :brand from your WhatsApp.',
        'connect' => 'Connect WhatsApp',
        'send_message' => 'Send this message to :brand on WhatsApp to connect your account:',
        'copy' => 'Copy message',
        'copied' => 'Copied',
        'or_number' => 'WhatsApp did not open? Copy the message and send it to :number on WhatsApp.',
        'code_message' => 'ربط :code',
        'open' => 'Open WhatsApp',
        'code_hint' => 'The code works once, for thirty minutes.',
        'linked_as' => 'Connected with :number.',
        'unlink' => 'Disconnect',
        'unlink_confirm' => 'Disconnect WhatsApp?',
        'unlinked' => 'WhatsApp disconnected.',
    ],
    'preferences' => [
        'channels' => 'What reaches you, and where',
        'channels_intro' => 'On the site, by email, or both, for each kind of notification.',
        'title' => 'Notifications',
        'intro' => 'Choose how we tell you about activity: in the bell on the site, by email, or both.',
        'saved' => 'Notification settings saved.',
        'type' => 'About',
        'in_app' => 'On the site',
        'email' => 'Email',
        'whatsapp' => 'WhatsApp',
        'telegram' => 'Telegram',
        'security_note' => 'Security notices (password, two-factor sign-in, locked account) are always emailed.',
        'newsletter' => [
            'label' => 'Newsletter and offers',
            'hint' => 'News, tips and offers from :brand by email. Off unless you choose it; you can stop any time.',
            'since' => 'You agreed on :date.',
        ],
        'groups' => [
            'security' => 'Security and sign-in',
            'partners' => 'Partner program',
            'account' => 'Account',
            'news' => 'News',
            'staff' => 'Staff alerts',
        ],
        'types' => [
            'new_login' => [
                'label' => 'New sign-ins',
                'hint' => 'Someone signs in from a browser you have not used before.',
            ],
            'welcome' => [
                'label' => 'Welcome',
                'hint' => 'When your account is created.',
            ],
            'partner_status' => [
                'label' => 'Partner program',
                'hint' => 'Your application is approved, declined or paused.',
            ],
            'partner_commission' => [
                'label' => 'Partner earnings',
                'hint' => 'Someone pays with your promo code.',
            ],
            'partner_payout' => [
                'label' => 'Partner payouts',
                'hint' => 'A payout is sent to your bank account.',
            ],
            'staff_partner_application' => [
                'label' => 'Partner applications',
                'hint' => 'Someone applies to the partner program.',
            ],
            'team_message' => [
                'label' => 'Messages from the team',
                'hint' => 'A message the :brand team writes to you.',
            ],
            'staff_partner_payout_request' => [
                'label' => 'Partner transfer requests',
                'hint' => 'A partner asks for their ready balance.',
            ],
            'staff_support_message' => [
                'label' => 'Support messages',
                'hint' => 'A message arrives: through the contact form or by email to the support inbox.',
            ],
            'staff_new_member' => [
                'label' => 'New members',
                'hint' => 'Someone creates an account.',
            ],
            'review_approved' => [
                'label' => 'Reviews',
                'hint' => 'Your review is approved and shown on the reviews page.',
            ],
            'staff_new_review' => [
                'label' => 'New reviews',
                'hint' => 'A member writes or changes a review; it waits for approval.',
            ],
            'staff_chat_message' => [
                'label' => 'Chat messages',
                'hint' => 'Someone writes on Telegram or WhatsApp: once per conversation, until the chat is opened or after an hour of quiet.',
            ],
            'staff_knowledge_review' => [
                'label' => 'Questions to review',
                'hint' => 'A question asked in the chats has no answer yet, or its answer was rated not helpful or flagged as wrong.',
            ],
            'staff_ai_question' => [
                'label' => 'New questions',
                'hint' => 'Someone asks the assistant a new question (Telegram, WhatsApp or the app).',
            ],
            'staff_ai_task' => [
                'label' => 'AI tasks and cost',
                'hint' => 'Each AI task done, with its cost (not the searches behind it).',
            ],
            'staff_post_published' => [
                'label' => 'Blog posts published',
                'hint' => 'An article goes live on the blog.',
            ],
            'staff_chat_started' => [
                'label' => 'New conversations',
                'hint' => 'Someone writes on Telegram or WhatsApp for the first time.',
            ],
            'staff_chat_linked' => [
                'label' => 'Chats linked to accounts',
                'hint' => 'A member links their Telegram or WhatsApp to their account.',
            ],
            'staff_daily_report' => [
                'label' => 'Daily report',
                'hint' => 'Every morning: yesterday’s visits, members, requests, payments and AI cost.',
            ],
            'staff_blog_comment' => [
                'label' => 'New blog comments',
                'hint' => 'A visitor or member comments on a blog post; opens the review page when it waits for review.',
            ],
            'staff_email_failed' => [
                'label' => 'Failed emails',
                'hint' => 'An email bounced, failed or was marked as spam.',
            ],
            'staff_health_failing' => [
                'label' => 'System health',
                'hint' => 'Once a day, when a system check is failing.',
            ],
            'announcement' => [
                'label' => 'Announcements',
                'hint' => 'News from the :brand team.',
            ],
            'security' => [
                'label' => 'Security notices',
                'hint' => 'Changes to your password or sign-in.',
            ],
            'follow_up_onboarding' => [
                'label' => 'Getting started',
                'hint' => 'A reminder to finish the guided start.',
            ],
            'follow_up_inactive' => [
                'label' => 'While you are away',
                'hint' => 'A note after a long time without signing in.',
            ],
            'staff_property_request' => [
                'label' => 'Visitors\' requests',
                'hint' => 'A visitor asks for a viewing, registers interest, wants a property, offers one or asks for a valuation.',
            ],
            'staff_ad_licences' => [
                'label' => 'Advertising licences',
                'hint' => 'Each morning, listed properties whose REGA advertising licence has ended or ends soon.',
            ],
            'staff_request_receipt' => [
                'label' => 'Request transfer receipts',
                'hint' => 'A visitor uploads the receipt of a deposit or fee they transferred for a request.',
            ],
            'staff_request_paid' => [
                'label' => 'Requests paid online',
                'hint' => 'A visitor pays a request\'s deposit or fee with Tabby or Tamara.',
            ],
        ],
    ],
    'settings' => 'Notification settings',
];
