<?php

// X0x0x0StoryParser — reads a story file and produces:
//   ->tokens[]        committable tokens (words + 　), markers EXCLUDED
//   ->markerBefore[i] for some token index i: the branch/merge marker sitting
//                     immediately before that token, pre-resolved to child/parent
//                     branch names via a LIFO stack scan (deterministic, so the
//                     committer can stay stateless across invocations).
//
// Marker syntax (validated, tag-style, LIFO):
//   >>>Label        dives into a nested story
//   <<<Label        surfaces from it (must match the open Label on top)
//
// The bracket direction carries the meaning, so the Label replaces the
// old DIVE / SURFACE words entirely. A marker is alone on its own line.
// Labels are slugs: [A-Za-z0-9][A-Za-z0-9_-]* (they end up in git ref
// names, e.g. hold/lvl00_story1). A line starting with >>> or <<< that
// is not a well-formed marker is an error, never a story word.
//
// This class has no Config/DB/web dependency, so it runs anywhere PHP + git do.
class X0x0x0StoryParser
{
    /** @var string[] committable tokens, markers removed */
    public array $tokens = [];
    /** @var array<int,array{action:string,label:string,child:string,parent:string}> */
    public array $markerBefore = [];

    public function __construct(string $storyFile)
    {
        if (!is_file($storyFile)) {
            throw new Exception("story file not found: $storyFile");
        }
        $lines = file($storyFile, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            throw new Exception("could not read story file: $storyFile");
        }
        // drop trailing blank lines (file terminator, not an intended gap)
        while (!empty($lines) && trim((string)end($lines)) === '') {
            array_pop($lines);
        }

        $stack     = [];   // open stories: ['label'=>,'child'=>,'parent'=>]
        $diveCount = 0;    // deterministic branch numbering
        $pending   = null; // marker waiting to attach to the next token

        foreach ($lines as $raw) {
            $line = rtrim((string)$raw, "\r");
            $trim = trim($line);

            if ($trim === '') {
                $this->pushToken("　", $pending);
                $pending = null;
            } elseif (preg_match('/^>>>([A-Za-z0-9][A-Za-z0-9_-]*)$/', $trim, $m)) {
                $this->guardPending($pending);
                $label  = $m[1];
                $parent = empty($stack) ? 'master' : end($stack)['child'];
                $child  = sprintf('lvl%02d_%s', $diveCount, $this->safe($label));
                $diveCount++;
                $entry   = ['label' => $label, 'child' => $child, 'parent' => $parent];
                $stack[] = $entry;
                $pending = ['action' => 'DIVE'] + $entry;
            } elseif (preg_match('/^<<<([A-Za-z0-9][A-Za-z0-9_-]*)$/', $trim, $m)) {
                $this->guardPending($pending);
                $label = $m[1];
                if (empty($stack)) {
                    throw new Exception("<<<$label with no open >>> marker");
                }
                $top = array_pop($stack);
                if ($top['label'] !== $label) {
                    throw new Exception("marker mismatch: <<<$label tried to close >>>{$top['label']}");
                }
                $pending = ['action' => 'SURFACE'] + $top;
            } elseif (str_starts_with($trim, '>>>') || str_starts_with($trim, '<<<')) {
                throw new Exception("malformed marker (want >>>Label or <<<Label, slug only): $trim");
            } elseif (preg_match('/DIVE>>>|<<<SURFACE/', $trim)) {
                throw new Exception("old marker syntax (DIVE>>> / <<<SURFACE) is no longer supported, use >>>Label / <<<Label: $trim");
            } else {
                $words = preg_split('/\s+/', $trim);
                if ($words === false) {
                    throw new Exception("could not split a story line into words: $trim");
                }
                foreach ($words as $w) {
                    if ($w === '') {
                        continue;
                    }
                    $this->pushToken($w, $pending);
                    $pending = null;
                }
            }
        }

        if (!empty($stack)) {
            throw new Exception("unclosed >>> marker(s): " . implode(', ', array_column($stack, 'label')));
        }
    }

    /**
     * @param array{action:string,label:string,child:string,parent:string}|null $marker
     */
    private function pushToken(string $tok, ?array $marker): void
    {
        $idx = count($this->tokens);
        $this->tokens[] = $tok;
        if ($marker !== null) {
            $this->markerBefore[$idx] = $marker;
        }
    }

    /**
     * @param array{action:string,label:string,child:string,parent:string}|null $pending
     */
    private function guardPending(?array $pending): void
    {
        if ($pending !== null) {
            $arrow = $pending['action'] === 'DIVE' ? '>>>' : '<<<';
            throw new Exception(
                "two markers with no word between is not supported yet: " .
                "$arrow{$pending['label']}"
            );
        }
    }

    private function safe(string $s): string
    {
        return trim((string)preg_replace('/[^A-Za-z0-9]+/', '_', $s), '_');
    }
}
