<?php

return [

    /*
    | In-app notification to the user after successful login (security / session awareness).
    | Disabled by default. Set NOTIFICATION_LOGIN_SUCCESS=true in .env to enable.
    */
    'notify_user_on_login_success' => (bool) env('NOTIFICATION_LOGIN_SUCCESS', false),

];
