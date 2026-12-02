<?php

/**
 * Class JournalEntryLister
 *
 * This class is responsible for finding and listing journal entries
 * in a specified directory structure.
 */

declare(strict_types=1);

class JournalEntryLister
{
    /**
     * @param list<string> $allowedExtensions
     */
    public function __construct(
        private readonly string $journalRoot,
        private readonly int $debugLevel = 0,
        private readonly array $allowedExtensions = ['md', 'html']
    ) {
    }

    /**
     * List journal entries for a given year, and optionally a month.
     *
     * @param string $year
     * @param string $month
     * @return list<array{path:string, filename:string, year:string, month:string, day:string, monthWord:string, title:string, ymd:string}>
     */
    public function listEntries(string $year, string $month): array
    {
        $entries = [];

        $baseDir = "{$this->journalRoot}/$year/$month";

        if (!is_dir($baseDir)) {
            return [];
        }

        $directory = new RecursiveDirectoryIterator($baseDir);
        $iterator = new RecursiveIteratorIterator($directory);

        foreach ($iterator as $fileInfo) {
            // The iterator's type doesn't say what it yields; it is SplFileInfo.
            if (!$fileInfo instanceof SplFileInfo) {
                continue;
            }
            if (!$fileInfo->isFile()) {
                if ($this->debugLevel >= 5) {
                    \PrintRob\Debug::printRob("Skipping what is not a file", false);
                    \PrintRob\Debug::printRob($fileInfo, false);
                }
                continue;
            }

            $extension = strtolower($fileInfo->getExtension());

            if (!in_array($extension, $this->allowedExtensions)) {
                if ($this->debugLevel >= 5) {
                    \PrintRob\Debug::printRob("Skipping invalid extension", false);
                    \PrintRob\Debug::printRob($extension, false);
                }
                continue;
            }

            $fullPath = $fileInfo->getPathname();
            $relativePath = str_replace($this->journalRoot . '/', '', $fullPath);

            if ($this->debugLevel >= 4) {
                \PrintRob\Debug::printRob("Valid file found", false);
                \PrintRob\Debug::printRob($fullPath, false);
            }

            $day = substr(basename($fullPath), 0, 2);
            $monthDigits = explode('/', $relativePath)[1];
            $monthStart = mktime(
                hour: 0,
                minute: 0,
                second: 0,
                month: intval(value: $monthDigits),
                day: 1
            );
            // mktime() gives false for a date it cannot make; show the digits then.
            $monthWord = $monthStart === false ? $monthDigits : date(format: 'F', timestamp: $monthStart);

            $entries[] = [
                'path' => $relativePath,
                'filename' => basename($fullPath),
                'year' => $year,
                'month' => $monthDigits,
                'day' => $day,
                'monthWord' => $monthWord,
                'title' => $this->extractTitle(basename($fullPath)),
                'ymd' => "$year$monthDigits$day", // for sorting
            ];
        }

        // Sort by filename descending (i.e., day and title)
        usort($entries, fn(array $a, array $b): int => strcmp($b['ymd'], $a['ymd']));

        return $entries;
    }

    /**
     * Extract the title from the filename.
     * This is a simple way to get the title without parsing the file.
     * The title is actually defined in the frontmatter of .md files
     * and in the <title> tag of .html files.
     *
     * @param string $filename
     * @return string
     */
    private function extractTitle(string $filename): string
    {
        $name = pathinfo($filename, PATHINFO_FILENAME);
        // preg_replace() gives null when it fails; keep the day digits then.
        $name = preg_replace('/^\d{2}/', '', $name) ?? $name;
        $name = str_replace('-', ' ', $name);
        return ucfirst($name);
    }
}
