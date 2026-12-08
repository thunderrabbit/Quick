<?php

class JournalEntryPoster
{
    public string $post_path;

    public function __construct(
        private readonly int $debug,
    ) {
    }

    /**
     * Create a post
     * @param array<int|string, mixed> $post_array the posted form
     * @return bool true if post was created
     */
    public function createPost(\Config\Settings $config, array $post_array): bool
    {
        if ($this->debug > 2) {
            \PrintRob\Debug::printRob(object: "inside createPost", exit: false);
            \PrintRob\Debug::printRob(object: $post_array, exit: false);
        }

        $title = $this->field($post_array, 'title');
        $content = $this->field($post_array, 'post_content');
        if (trim($title) === '' && trim($content) === '') {
            return false;
        }

        /* $post_array = Array
(
    [time] => 20:00
    [date] => Friday 2 February 2024
    [title] => Creating posts with Quick
    [post_content] => I'm really glad to have this working. I can now create posts from the web interface.

    I just need to create one more class or so to actually save the posts.

    Just a simple matter of programming!
) */
        // Parse the date and time
        $date = $this->field($post_array, 'date');
        $time = $this->field($post_array, 'time');
        $tags = $this->field($post_array, 'tags');
        // remove ^M from the end of the lines of the content
        $content = str_replace(search: "\r", replace: "", subject: $content);

        $file_path = $this->createFilePath(title: $title, date: $date, config: $config);

        $frontmatter = $this->createFrontMatter(
            title: $title,
            date: $date,
            time: $time,
            tags: $tags,
            offset: $this->field($post_array, 'tz_offset'),
        );

        // Create file path if it doesn't exist
        $dir = dirname(path: $file_path);
        if (!is_dir(filename: $dir)) {
            mkdir(directory: $dir, permissions: 0755, recursive: true);
        }
        $file = fopen(filename: $file_path, mode: "w");
        if ($file === false) {
            // Stop loudly, as the fwrite() below did: returning false would
            // show an empty form with no word that the entry was not saved.
            throw new RuntimeException("Unable to open $file_path for writing");
        }
        // write time and date at top of the file
        fwrite(stream: $file, data: $frontmatter);
        fwrite(stream: $file, data: "\n");
        fwrite(stream: $file, data: $content);
        fclose(stream: $file);

        // return path after removing the app path
        $this->post_path = str_replace(search: $config->post_path_journal, replace: "", subject: $file_path);

        return true;
    }

    /**
     * One field of the posted form as text. A field that was not sent, or
     * came as an array (name[]=...), counts as empty.
     *
     * @param array<int|string, mixed> $post_array the posted form
     */
    private function field(array $post_array, string $name): string
    {
        $value = $post_array[$name] ?? '';
        return is_string($value) ? $value : '';
    }

    private function createFrontMatter(string $title, string $date, string $time, string $tags, string $offset = ''): string
    {
        // The browser sends its own UTC offset; anything odd falls back to JST
        if (!preg_match('/^[+-](0\d|1[0-4]):[0-5]\d$/', $offset)) {
            $offset = '+09:00';
        }
        $dateObject = $this->parseDate(date: $date);

        $year = $dateObject->format(format: 'Y');
        $month = $dateObject->format(format: 'm');
        $day = $dateObject->format(format: 'd');

        $frontmatter = "---\n";
        $frontmatter .= "title: " . YamlString::quote($title) . "\n";
        // "life, journal, fun" => ["life", "journal", "fun"]
        $quoted_tags = implode(", ", array_map(YamlString::quote(...), explode(", ", $tags)));
        $frontmatter .= "tags: [ \"$year\", $quoted_tags ]\n";
        $frontmatter .= "author: Rob Nugen\n";
        $frontmatter .= "date: $year-$month-{$day}T$time:00$offset\n";      // :00 so Hugo will parse datetime properly
        $frontmatter .= "draft: false\n";
        $frontmatter .= "---\n";

        return $frontmatter;
    }

    /**
     * Only the day matters here, so the trailing zone name the form adds
     * ("JST", "AEDT", "GMT+5:30") is dropped rather than risk PHP not knowing it.
     */
    private function parseDate(string $date): DateTime
    {
        $dayOnly = preg_replace(pattern: '/\s+(?:[A-Za-z]{2,5}|(?:GMT|UTC)[+-][\d:]+)$/', replacement: '', subject: $date);

        // preg_replace() gives null when it fails; DateTime gets the date as typed then.
        return new DateTime(datetime: $dayOnly ?? $date);
    }

    private function createFilePath(string $title, string $date, \Config\Settings $config): string
    {
        $url_title = $this->createUrlTitle(title: $title);
        // Parse $date = 'Saturday 3 February 2024 JST' to date so we can get numeric year month and day
        $dateObject = $this->parseDate(date: $date);

        $year = $dateObject->format(format: 'Y');
        $month = $dateObject->format(format: 'm');
        $day = $dateObject->format(format: 'd');

        $file_path = "$config->post_path_journal/$year/$month/$day$url_title.md";

        return $file_path;
    }

    private function createUrlTitle(string $title): string
    {
        // The patterns run in this order, each on what the one before left.
        $url_title = preg_replace(
            pattern: [
                "/'/",                  // remove single quotes so I'm and It's don't become I-m and It-s
                "/[^a-zA-Z0-9\w]/",     // replace "?' " with "-"
                "/-+/",                 // replace multiple hyphens with a single hyphen
            ],
            replacement: ["", "-", "-"],
            subject: $title,
        );
        if ($url_title === null) {
            // The raw title could hold a slash; never let it into a path.
            throw new RuntimeException("Unable to make a file name from the title");
        }

        // remove leading and trailing hyphens
        $url_title = trim(string: $url_title, characters: "-");

        // convert to lowercase
        $url_title = strtolower(string: $url_title);

        return $url_title;
    }
}
