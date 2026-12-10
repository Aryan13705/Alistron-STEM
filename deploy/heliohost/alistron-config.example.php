<?php
// Contact form settings for HelioHost.
//
// Copy this file to alistron-config.php and upload it to the home folder (the
// folder that contains httpdocs/), NOT into httpdocs itself, so the API key is
// never web-accessible. Never commit the real file: .gitignore excludes it.

return [
    // Enquiries are queued in private/mail-queue/ and sent through
    // https://resend.com to RESEND_TO_EMAIL with Reply-To set to the visitor,
    // so replying answers them directly. Emails queued while the key is empty
    // go out once it is filled in.
    'RESEND_API_KEY' => 're_xxxxxxxxxxxxxxxxxxxxxxxx',
    'RESEND_FROM_EMAIL' => 'noreply@alistron.in', // on a domain verified in Resend
    'RESEND_TO_EMAIL' => 'contact@alistron.in',

    // Optional phone alerts. Create a bot with @BotFather in Telegram, send it
    // any message, then get your chat id from
    // https://api.telegram.org/bot<TOKEN>/getUpdates (message.chat.id).
    'TELEGRAM_BOT_TOKEN' => '',
    'TELEGRAM_CHAT_ID' => '',
];
