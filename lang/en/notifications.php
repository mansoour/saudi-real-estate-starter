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
        'staff_payment_receipt' => [
            'title' => ':name sent a transfer receipt',
            'body' => ':amount, :reference. Confirm or reject it.',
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
Orders: :checkouts placed, :paid paid
Payments: :payments (:amount)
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
        'order_placed' => [
            'title' => 'Order #:number placed',
            'body' => 'Total :total, paid by :method. We will keep you posted.',
        ],
        'order_paid' => [
            'title' => 'Payment received for order #:number',
            'body' => 'Thank you. We are preparing your order.',
        ],
        'order_shipped' => [
            'title' => 'Order #:number is on its way',
            'body' => 'Shipped with :carrier. Tracking number: :tracking.',
        ],
        'order_shipment' => [
            'title' => 'Update on order #:number',
            'body' => 'Your parcel: :status.',
        ],
        'order_delivered' => [
            'title' => 'Order #:number delivered',
            'body' => 'We hope you enjoy it. Tell us how it went.',
        ],
        'order_digital' => [
            'title' => 'Your items from order #:number are ready',
            'body' => 'Your downloads, codes or access details are below and on your order page.',
        ],
        'order_cancelled' => [
            'title' => 'Order #:number cancelled',
            'body' => 'Reason: :reason',
        ],
        'order_refunded' => [
            'title' => 'Refund for order #:number',
            'body' => ':amount is on its way back to you.',
        ],
        'order_message' => [
            'title' => 'Message about order #:number',
            'body' => ':message',
        ],
        'order_request_answered' => [
            'title' => 'Your :type request for order #:number',
            'body' => 'Your request was :answer. :note',
        ],
        'cart_reminder' => [
            'title' => 'You left something in your cart',
            'body' => ':count items are waiting for you.',
        ],
        'review_reply' => [
            'title' => 'The store replied to your review',
            'body' => 'About :product.',
        ],
        'staff_new_order' => [
            'title' => 'New order #:number: :total',
            'body' => 'From :name.',
        ],
        'staff_order_paid_late' => [
            'title' => 'Order #:number was paid after it lapsed',
            'body' => ':name paid :total; the order is open again. Check its stock.',
        ],
        'staff_manual_delivery' => [
            'title' => 'Order #:number needs delivering by hand',
            'body' => ':items',
        ],
        'staff_order_request' => [
            'title' => 'Request on order #:number',
            'body' => ':name asks for a :type.',
        ],
        'staff_low_stock' => [
            'title' => 'Running low: :product',
            'body' => ':count left.',
        ],
        'staff_product_review' => [
            'title' => 'New review of :product',
            'body' => ':name gave :rating out of 5.',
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
            'orders' => 'Orders',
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
            'staff_payment_receipt' => [
                'label' => 'Transfer receipts',
                'hint' => 'A member uploads a bank or wallet transfer receipt to confirm.',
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
            'staff_journey_completed' => [
                'label' => 'Onboarding completed',
                'hint' => 'Someone finishes the getting-started questions.',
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
                'hint' => 'Every morning: yesterday’s visits, members, checkouts, payments and AI cost.',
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
            'order_placed' => [
                'label' => 'Orders placed',
                'hint' => 'Your order is received.',
            ],
            'order_paid' => [
                'label' => 'Payments',
                'hint' => 'Your payment for an order is confirmed.',
            ],
            'order_shipped' => [
                'label' => 'Shipping',
                'hint' => 'Your order leaves our store.',
            ],
            'order_shipment' => [
                'label' => 'Shipment updates',
                'hint' => 'Your parcel is out for delivery or came back.',
            ],
            'order_delivered' => [
                'label' => 'Deliveries',
                'hint' => 'Your order is delivered.',
            ],
            'order_digital' => [
                'label' => 'Digital deliveries',
                'hint' => 'What you bought online is ready.',
            ],
            'order_cancelled' => [
                'label' => 'Cancellations',
                'hint' => 'An order of yours is cancelled.',
            ],
            'order_refunded' => [
                'label' => 'Refunds',
                'hint' => 'Money from an order is given back.',
            ],
            'order_message' => [
                'label' => 'Messages about orders',
                'hint' => 'The store writes to you about an order.',
            ],
            'order_request_answered' => [
                'label' => 'Answers to requests',
                'hint' => 'The store answers your cancellation or return request.',
            ],
            'cart_reminder' => [
                'label' => 'Cart reminders',
                'hint' => 'You left items in your cart.',
            ],
            'review_reply' => [
                'label' => 'Review replies',
                'hint' => 'The store replies to your review.',
            ],
            'staff_new_order' => [
                'label' => 'New orders',
                'hint' => 'An order is paid, or placed with cash on delivery.',
            ],
            'staff_order_paid_late' => [
                'label' => 'Orders paid late',
                'hint' => 'An order is paid after it was cancelled for not being paid.',
            ],
            'staff_manual_delivery' => [
                'label' => 'Deliveries by hand',
                'hint' => 'A paid digital item waits for staff (manual, or no codes or files left).',
            ],
            'staff_order_request' => [
                'label' => 'Customer requests',
                'hint' => 'A customer asks to cancel or return.',
            ],
            'staff_low_stock' => [
                'label' => 'Low stock',
                'hint' => 'A product reaches its warning level.',
            ],
            'staff_product_review' => [
                'label' => 'Product reviews',
                'hint' => 'A customer reviews a product.',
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
        ],
    ],
    'settings' => 'Notification settings',
];
