<?php

declare(strict_types=1);

class JournalEntryParser
{
    private string $filePath;

    public function __construct(string $filePath)
    {
        $this->filePath = $filePath;
    }

    /**
     * @return array{title:string, tags:string, date:string, time:string, post_content:string} what the poster form takes
     */
    public function parse(): array
    {
        $content = file_get_contents($this->filePath);
        if ($content === false) {
            throw new RuntimeException("Unable to read file: {$this->filePath}");
        }

        // Split frontmatter and body
        $parts = preg_split('/^-{3,}\R/m', $content, 3);
        if ($parts === false || count($parts) < 3) {
            throw new RuntimeException("Invalid frontmatter format.");
        }

        $frontmatter = trim($parts[1]);
        $body = ltrim($parts[2]);

        // Parse frontmatter
        $fields = $this->parseFrontmatter($frontmatter);

        // A hand-written entry can put a [list] or a bare word on any key,
        // so say which of the two each value is before using it.
        $date = $fields['date'] ?? 'now';
        if (!is_string($date)) {
            throw new RuntimeException("Invalid frontmatter: date is a list.");
        }
        $title = $fields['title'] ?? '';
        $tags = $fields['tags'] ?? '';

        // Format date & time for the form
        $dt = new DateTime($date);
        $formattedDate = $dt->format('l j F Y'); // e.g. Tuesday 11 February 2025
        $formattedTime = $dt->format('H:i');

        return [
            'title' => is_array($title) ? implode(', ', $title) : $title,
            'tags' => is_array($tags) ? implode(', ', $tags) : $tags,
            'date' => $formattedDate,
            'time' => $formattedTime,
            'post_content' => rtrim($body) . "\n",  // Ensure trailing newline
        ];
    }

    /**
     * @return array<string, string|list<string>> a frontmatter key to its value, or to its list for tags
     */
    private function parseFrontmatter(string $text): array
    {
        $lines = explode("\n", $text);
        $data = [];

        foreach ($lines as $line) {
            if (preg_match('/^(\w+):\s*(.*)$/', trim($line), $matches)) {
                $key = $matches[1];
                $value = trim($matches[2]);

                // Handle quoted strings (JournalEntryPoster writes them with
                // YamlString::quote(), so \" and \\ need undoing)
                if (preg_match('/^"(.*)"$/', $value, $m)) {
                    $data[$key] = \YamlString::unquote($m[1]);
                }
                // Handle tag arrays
                elseif (str_starts_with($value, '[') && str_ends_with($value, ']')) {
                    $value = trim($value, '[] ');
                    // Each "..." in turn, so a tag holding \" stays whole.
                    // Hand-written entries may have bare tags; split those on commas.
                    if (preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"/', $value, $quoted)) {
                        $tags = array_map(\YamlString::unquote(...), $quoted[1]);
                    } else {
                        $tags = array_map(fn($t) => trim($t, '" '), explode(',', $value));
                    }
                    $data[$key] = $tags;
                }
                // Handle other values as-is
                else {
                    $data[$key] = $value;
                }
            }
        }

        return $data;
    }
}
