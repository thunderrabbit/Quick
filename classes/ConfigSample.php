<?php

class Config
{
    public string $domain_name = 'quick.robnugen.com';  // used for cookies
    public string $app_path = '/home/barefoot_rob/quick.robnugen.com';
    public string $post_path_journal = '/home/barefoot_rob/barefoot_rob_journal/content/journal';
    public string $storyFile = "/home/barefoot_rob/x0x0x0/x0x0x0.txt";

    public string $dbHost = "localhost";
    public string $dbUser = "";
    public string $dbPass = "";
    public string $dbName = "";

    // Errors go to the error log. true puts them on screen; never on a site
    // strangers can reach.
    public bool $display_errors = false;
}
