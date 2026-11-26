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
            'body' => 'Start with your plan: answer a few questions and see the steps that fit you.',
            'trial' => 'Your free trial runs until :date: the AI assistant and the trial allowances work until then. After it, choose a paid plan to keep using them.',
        ],
        'plan_changed' => [
            'title' => 'Your plan is now :plan',
            'body' => 'See what it includes on the Plans and pricing page.',
        ],
        'payment_received' => [
            'title' => 'Payment received: :plan is active',
            'body' => 'You paid :amount. Your plan runs until :until.',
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
        'payment_rejected' => [
            'title' => 'We could not confirm your transfer (:reference)',
            'body' => ':note',
        ],
        'pack_received' => [
            'title' => 'Extra uses added: :pack',
            'body' => 'You paid :amount. They count in this period.',
        ],
        'uses_gifted' => [
            'title' => 'A gift from :brand: :amount extra uses of :feature',
            'body' => ':note',
            'default_body' => 'They are added to your plan now. See them on your usage page.',
        ],
        'team_message' => [
            'title' => ':subject',
            'body' => ':message',
        ],
        'staff_cancellation_request' => [
            'title' => ':name asked for a refund',
            'body' => ':amount, :reference. Reason: :reason.',
        ],
        'staff_payment_receipt' => [
            'title' => ':name sent a transfer receipt',
            'body' => ':amount, :reference. Confirm or reject it.',
        ],
        'staff_partner_payout_request' => [
            'title' => ':name asked for a transfer',
            'body' => ':amount is ready to transfer.',
        ],
        'checkout_reminder' => [
            'title' => 'Your :plan subscription is waiting',
            'body' => 'You were one step away from :plan (:period). Your choices are saved: finish whenever you are ready. :offer',
        ],
        'renewal_invoice' => [
            'title' => 'Your :plan renewal is ready to pay',
            'body' => ':amount. Your plan ends on :date; pay before then to keep it without a gap.',
        ],
        'subscription_ending' => [
            'title' => 'Your :plan plan ends on :date',
            'body' => 'Renew from Plan and billing to keep its features.',
        ],
        'staff_support_message' => [
            'title' => 'New support message from :name',
            'body' => 'Topic: :topic.',
        ],
        'staff_forum_report' => [
            'title' => 'New report: :reason',
            'body' => 'In “:thread”.',
        ],
        'staff_new_member' => [
            'title' => 'New member: :name',
            'body' => ':email · signed up with :method.',
        ],
        'staff_new_subscription' => [
            'title' => ':name is now on :plan',
            'body' => 'A member was put on a plan.',
        ],
        'staff_new_thread' => [
            'title' => 'New thread by :name',
            'body' => '“:thread”',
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
        'staff_payment_started' => [
            'title' => ':name started a payment',
            'body' => ':item · :amount · :method',
        ],
        'staff_checkout_opened' => [
            'title' => 'Checkout opened: :plan',
            'body' => ':name · :period',
        ],
        'staff_promo_used' => [
            'title' => 'Promo code :code used',
            'body' => ':name paid :amount.',
        ],
        'staff_post_published' => [
            'title' => 'Published: :post',
            'body' => 'On the blog now.',
        ],
        'staff_forum_reply' => [
            'title' => ':name replied in “:thread”',
            'body' => '«:excerpt»',
        ],
        'staff_telegram_answered' => [
            'title' => 'Chat question with an answer: “:thread”',
            'published' => 'Published in the forums with its answer.',
            'review' => 'Waiting for your review in Admin > Knowledge > Forum.',
        ],
        'staff_telegram_unanswered' => [
            'title' => 'Chat question: “:thread”',
            'published' => 'Published in the forums, waiting for an answer.',
            'review' => 'Waiting for your review in Admin > Knowledge > Forum.',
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
Checkouts: :checkouts opened, :paid paid
Payments: :payments (:amount)
AI: :ai_calls tasks, $:ai_cost',
        ],
        'staff_blog_comment' => [
            'title' => 'New comment by :name on “:post”',
            'body' => ':excerpt',
        ],
        'staff_extension_connected' => [
            'title' => ':name connected the Chrome extension',
            'body' => 'A new extension connection.',
        ],
        'staff_email_failed' => [
            'title' => 'Email to :email: :email_status',
            'body' => 'An email could not be delivered. Check the address and the email log.',
        ],
        'staff_health_failing' => [
            'title' => ':count system check failing|:count system checks failing',
            'body' => ':checks',
        ],
        'profile_comment' => [
            'title' => ':name commented on your profile',
            'body' => ':excerpt',
        ],
        'forum_reply' => [
            'title' => ':name replied to “:thread”',
            'body' => ':excerpt',
        ],
        'forum_mention' => [
            'title' => ':name mentioned you in “:thread”',
            'body' => ':excerpt',
        ],
        'forum_answer' => [
            'title' => 'Your reply was marked as the answer',
            'body' => ':name marked your reply in “:thread” as the answer.',
        ],
        'forum_telegram_answered' => [
            'title' => 'Answered in the forums: “:thread”',
            'body' => 'A question asked in the chats, with its answer.',
        ],
        'forum_telegram_unanswered' => [
            'title' => 'A question waiting for an answer: “:thread”',
            'body' => 'Asked in the chats. Can you help?',
        ],
        'forum_rating' => [
            'title' => ':name found your post helpful',
            'body' => 'In “:thread”.',
        ],
        'announcement' => [
            'title' => 'Announcement',
        ],
        'follow_up_trial_ending' => [
            'title' => 'Your free trial ends on :date',
            'body' => 'Choose a plan before then to keep everything you use now, without a break.',
        ],
        'follow_up_trial_ended' => [
            'title' => 'Your free trial has ended',
            'body' => 'Pick a plan to get the AI assistant and the higher allowances back. Everything you added is still here.',
        ],
        'follow_up_plan_ended' => [
            'title' => 'Your :plan plan has ended',
            'body' => 'Your tasks and settings are kept. Renew from the pricing page to get its features back.',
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
    ],
    'cancellation' => [
        'refunded' => [
            'title' => 'Your refund request is approved',
            'body' => 'We have sent the amount back to the payment method you used; it may take a few working days to show in your account, depending on your bank. Your paid subscription has stopped and your account is now on the free plan; you can subscribe again any time. :note',
        ],
        'ended' => [
            'title' => 'Your paid subscription has stopped',
            'body' => 'Your account is now on the free plan; you can subscribe again any time. :note',
        ],
        'declined' => [
            'title' => 'Our answer to your refund request',
            'body' => 'We reviewed your request and could not accept it; your subscription continues as it is. :note',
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
            'billing' => 'Subscription and payments',
            'partners' => 'Partner program',
            'account' => 'Account',
            'community' => 'Community',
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
            'payment_received' => [
                'label' => 'Payments',
                'hint' => 'A payment is confirmed and your plan starts.',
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
            'payment_rejected' => [
                'label' => 'Transfers not confirmed',
                'hint' => 'Staff could not confirm a bank or wallet transfer you made.',
            ],
            'pack_received' => [
                'label' => 'Extra uses',
                'hint' => 'Extra uses you bought are added.',
            ],
            'uses_gifted' => [
                'label' => 'Extra uses from :brand',
                'hint' => 'The :brand team gives you extra uses.',
            ],
            'team_message' => [
                'label' => 'Messages from the team',
                'hint' => 'A message the :brand team writes to you.',
            ],
            'cancellation_answered' => [
                'label' => 'Refund requests',
                'hint' => 'We answer your refund request.',
            ],
            'staff_cancellation_request' => [
                'label' => 'Refund requests',
                'hint' => 'A member asks for a refund under the refund policy.',
            ],
            'staff_payment_receipt' => [
                'label' => 'Transfer receipts',
                'hint' => 'A member uploads a bank or wallet transfer receipt to confirm.',
            ],
            'staff_partner_payout_request' => [
                'label' => 'Partner transfer requests',
                'hint' => 'A partner asks for their ready balance.',
            ],
            'renewal_invoice' => [
                'label' => 'Renewal bills',
                'hint' => 'With automatic renewal: your next bill, before your plan ends.',
            ],
            'checkout_reminder' => [
                'label' => 'Checkout reminders',
                'hint' => 'You left checkout before paying.',
            ],
            'subscription_ending' => [
                'label' => 'Plan ending',
                'hint' => 'A reminder before your paid plan ends.',
            ],
            'plan_changed' => [
                'label' => 'Plan changes',
                'hint' => 'Your plan is changed.',
            ],
            'staff_support_message' => [
                'label' => 'Support messages',
                'hint' => 'A message arrives: through the contact form or by email to the support inbox.',
            ],
            'staff_forum_report' => [
                'label' => 'Reports',
                'hint' => 'A member reports a post or a profile comment.',
            ],
            'staff_new_member' => [
                'label' => 'New members',
                'hint' => 'Someone creates an account.',
            ],
            'staff_new_subscription' => [
                'label' => 'New subscribers',
                'hint' => 'A member is put on a plan.',
            ],
            'staff_new_thread' => [
                'label' => 'New forum threads',
                'hint' => 'A member starts a thread.',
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
            'staff_payment_started' => [
                'label' => 'Payments started',
                'hint' => 'A member starts paying (online or by transfer).',
            ],
            'staff_checkout_opened' => [
                'label' => 'Checkouts opened',
                'hint' => 'A member or visitor opens checkout for a plan.',
            ],
            'staff_promo_used' => [
                'label' => 'Promo codes used',
                'hint' => 'A payment with a promo code is paid.',
            ],
            'staff_journey_completed' => [
                'label' => 'Onboarding completed',
                'hint' => 'Someone finishes the getting-started questions.',
            ],
            'staff_post_published' => [
                'label' => 'Blog posts published',
                'hint' => 'An article goes live on the blog.',
            ],
            'staff_forum_reply' => [
                'label' => 'Forum replies',
                'hint' => 'Someone replies in the community.',
            ],
            'staff_telegram_answered' => [
                'label' => 'Chat questions with a helpful answer',
                'hint' => 'A chat question with a verified or helpful answer is published, or waits for review.',
            ],
            'staff_telegram_unanswered' => [
                'label' => 'Other chat questions (no helpful answer)',
                'hint' => 'A chat question without a helpful answer is published, or waits for review.',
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
            'staff_extension_connected' => [
                'label' => 'Extension connections',
                'hint' => 'A member connects the Chrome extension.',
            ],
            'staff_email_failed' => [
                'label' => 'Failed emails',
                'hint' => 'An email bounced, failed or was marked as spam.',
            ],
            'staff_health_failing' => [
                'label' => 'System health',
                'hint' => 'Once a day, when a system check is failing.',
            ],
            'forum_reply' => [
                'label' => 'Replies to my threads',
                'hint' => 'Someone answers a thread you started.',
            ],
            'forum_mention' => [
                'label' => 'Mentions',
                'hint' => 'Someone writes @ followed by your username.',
            ],
            'forum_answer' => [
                'label' => 'Accepted answers',
                'hint' => 'Your reply is marked as the answer.',
            ],
            'forum_rating' => [
                'label' => 'Helpful votes',
                'hint' => 'Someone finds your post helpful.',
            ],
            'forum_telegram_answered' => [
                'label' => 'Chat questions with a helpful answer',
                'hint' => 'A question asked in the chats is published in the forums with its answer.',
            ],
            'forum_telegram_unanswered' => [
                'label' => 'Other chat questions (no helpful answer)',
                'hint' => 'A question asked in the chats is published in the forums, waiting for someone to answer.',
            ],
            'profile_comment' => [
                'label' => 'Comments on my profile',
                'hint' => 'Someone leaves a comment on your community profile.',
            ],
            'announcement' => [
                'label' => 'Announcements',
                'hint' => 'News from the :brand team.',
            ],
            'security' => [
                'label' => 'Security notices',
                'hint' => 'Changes to your password or sign-in.',
            ],
            'follow_up_trial_ending' => [
                'label' => 'Trial ending soon',
                'hint' => 'A reminder a few days before your free trial ends.',
            ],
            'follow_up_trial_ended' => [
                'label' => 'Trial ended',
                'hint' => 'A note after your free trial ends, with the plans.',
            ],
            'follow_up_plan_ended' => [
                'label' => 'Plan ended',
                'hint' => 'A note after a paid plan ends without a renewal.',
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
        ],
    ],
    'settings' => 'Notification settings',
];
