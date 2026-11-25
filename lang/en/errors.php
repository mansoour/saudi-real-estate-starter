<?php

// Messages for stable API error codes (the `error.code` field). Exported to client apps.
return [
    'unauthenticated' => 'Please sign in to continue.',
    'maintenance' => 'The site is closed for maintenance. Please try again shortly.',
    'forbidden' => 'You do not have permission to do that.',
    'not_found' => 'We could not find what you were looking for.',
    'method_not_allowed' => 'That action is not supported here.',
    'conflict' => 'This request conflicts with the current state of the record.',
    'session_expired' => 'Your session expired. Please refresh the page and try again.',
    'rate_limited' => 'Too many requests. Please wait a moment and try again.',
    'validation_failed' => 'Some information needs your attention.',
    'stale_revision' => 'This record was changed elsewhere. Reload it to see the latest version before saving.',
    'email_unverified' => 'Please verify your email address first.',
    'request_failed' => 'The request could not be completed.',
    'server_error' => 'Something went wrong on our side. Please try again later.',
    'token_scope' => 'This connection is not allowed to do that.',
    'pairing_code_invalid' => 'This connection code is not valid or has expired. Check the code shown in your extension.',
    'pairing_expired' => 'This connection request has expired. Start again from the extension.',
    'network' => 'We could not reach :brand. Check your connection and try again.',
    'feature_unavailable' => 'This feature is not available on your plan right now.',
    'extension_outdated' => 'This version of the :brand extension is no longer supported. Update it to version :minimum or later.',
    'plan_limit_reached' => 'You have reached your plan\'s limit of :limit. Remove one to add another.',
    'ai_unavailable' => 'Smart matching is not available right now. Fill the remaining fields yourself or try again later.',
];
