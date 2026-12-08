<?php

// Copy to site_config.php in the same directory (the project root, above
// public/), fill it in, and chmod 600 it. It is gitignored: each server has
// its own. Config\Settings documents every key and checks them all when
// Quick starts; a missing, empty or misspelled one answers 503 and says
// which in the error log.
//
// Set only what this server needs. Every key left out takes the default in
// Config\Settings, so a new one reaches this server without editing here.
// app_path is not a key: it is always the directory this file is in.

return [
    // Required.
    'dbHost' => 'mysql.example.com',
    'dbName' => '',
    'dbUser' => '',
    'dbPass' => '',
    'post_path_journal' => '/home/barefoot_rob/barefoot_rob_journal/content/journal',
    'storyFile' => '/home/barefoot_rob/x0x0x0/x0x0x0.txt',  // the story the commit messages tell

    // Optional, shown with their defaults.
    // 'domain_name' => '',  // read nowhere; the login cookie is __Host-quill
    // 'display_errors' => false,  // never true on a site strangers can reach
];
