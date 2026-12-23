<?php

declare(strict_types=1);

return [
    /*
    | Documents live on their own private disk, registered at runtime so the
    | host's config/filesystems.php is never edited. Bytes are only served
    | through a controller that checks access first.
    */
    'disk' => 'magna_dms',

    'max_upload_kilobytes' => 25600, // 25 MB

    /*
    | Refused on upload. Defence in depth: files sit on a private disk under a
    | generated name and are only streamed back as attachments.
    */
    'blocked_upload_extensions' => [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phps', 'phtml', 'pht', 'phar',
        'exe', 'com', 'bat', 'cmd', 'msi', 'scr', 'hta', 'cpl', 'jar',
        'sh', 'bash', 'zsh', 'ksh', 'csh', 'run', 'bin',
        'js', 'mjs', 'jse', 'vbs', 'vbe', 'wsf', 'wsh', 'ws', 'ps1', 'psm1', 'psc1',
        'jsp', 'jspx', 'asp', 'aspx', 'cgi', 'pl', 'py', 'rb',
        'dll', 'so', 'dylib', 'sys', 'reg',
    ],

    /*
    | Seed values for the default plan: documents ON and unlimited, so a fresh
    | install simply works. The live default plan and every per-workspace grant
    | are data, edited in the admin panel — set a limit, or switch the default
    | off and grant workspaces one by one, without a deploy. A null limit means
    | unlimited.
    */
    'default_plan' => [
        'enabled' => true,
        'storage_mb' => null,
        'files' => null,
    ],
];
