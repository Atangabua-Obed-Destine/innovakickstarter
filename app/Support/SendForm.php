<?php

namespace App\Support;

use App\Models\TrackCurriculumActivity;

/**
 * The fields of the page where a lesson is sent. Each lesson asks for its own things (a commit, a live page, a
 * notebook, a post, screenshots), so the page shows only those and names them the way the lesson does.
 */
class SendForm
{
    /**
     * @return array{link: ?array, live: ?array, text: bool, files: ?array}
     *   link and live: name, help, want (what the page checks the address for: commit, repo, post, notebook, page, any)
     */
    public static function for(TrackCurriculumActivity $a): array
    {
        $asks = (array) $a->evidence_requirements;
        $has = fn (string ...$x) => (bool) array_intersect($asks, $x);
        $kind = LessonShape::kind($a)['kind'];
        $unity = ($a->build_check['kind'] ?? null) === 'unity';
        $git = $has('github_repo', 'github_commit');

        $link = match (true) {
            $unity => ['Link to your GitHub repository', 'It is public, with the Unity project at its root.', 'repo'],
            $has('github_commit') => ['Link to your commit or pull request', 'On GitHub, press the message of your last commit, then copy the address of that page.', 'commit'],
            $has('github_repo') => ['Link to your GitHub repository', 'Set it to public, so your reviewer can open it.', 'repo'],
            $has('social_post') => ['Link to your post', 'On LinkedIn: press the three dots on your post, then "Copy link to post".', 'post'],
            $has('url') && $kind === 'notebook' => ['Link to your notebook', 'In Colab: Share, then "Anyone with the link", then copy the link.', 'notebook'],
            $has('url') => ['Link to your work', 'Open it in a private window first: if you can see it there, your reviewer can too.', 'any'],
            $asks === [] => ['Link to your work', 'If your work has a link: a repository, a page or a document.', 'any'],
            default => null,
        };
        // The lesson asks for the code and for the thing itself running. An API address and an itch.io page have their own field.
        $live = $git && $has('url') && empty($a->api_contract['checks']) && !$unity
            ? ['Link that opens the result', $kind === 'notebook' ? 'Your notebook, dashboard or app, for anyone with the link.' : 'Your live page or app, not the code.', 'page'] : null;
        $files = match (true) {
            $asks === [] => ['Files', 'If your work has files: pictures, a PDF, a document or a zip.'],
            $has('screenshot') && $has('file_upload', 'presentation') => ['Screenshots and files', 'Give each one a clear name.'],
            $has('screenshot') => ['Your screenshots', 'Take only the part that matters, and hide passwords and private data.'],
            $has('presentation') => ['Your slides', 'As PDF, so they look the same everywhere.'],
            $has('file_upload') => ['Your file', 'A PDF or document with a clear name.'],
            $has('video') => ['Your video or files', 'Short videos only (10 MB). A longer one goes on YouTube: put its link in the link field.'],
            default => null,
        };
        $row = fn (?array $x) => $x ? ['name' => $x[0], 'help' => $x[1]] + (isset($x[2]) ? ['want' => $x[2]] : []) : null;

        return ['link' => $row($link), 'live' => $row($live), 'text' => $asks === [] || $has('text'), 'files' => $row($files)];
    }
}
