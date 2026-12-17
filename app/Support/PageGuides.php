<?php

namespace App\Support;

use App\Services\StandingService;

/**
 * "How this works": a short guide for each main fellow page. It opens by itself the
 * first time (when 'auto' is on) and stays behind the "?" button in the header.
 * Keep each guide to 3 or 4 steps, in plain words, and true to what the page does.
 */
class PageGuides
{
    protected const GUIDES = [
        'dashboard' => ['page' => 'Dashboard', 'title' => 'How your dashboard works', 'auto' => true, 'steps' => [
            ['☀️', 'Start with "Today"', 'The list at the top shows the few things to do today. Press the button beside a task to open it.'],
            ['✅', 'Tasks tick themselves', 'Do the task, then come back here: it is ticked. You don\'t have to report it to anyone.'],
            ['📏', 'Keep your weekly bar', 'Each week, be active on {active} days, practise on {practice} days and do at least {progress} in your curriculum. The line under the list tells you what is left.'],
            ['🙋', 'Stuck? Ask', 'Open AI Mentor for a quick hint, or Ask a Human to write to the team. Both are in the menu.'],
        ]],
        'curriculum.index' => ['page' => 'Curriculum', 'title' => 'How the curriculum works', 'auto' => true, 'steps' => [
            ['👉', 'Follow the big card at the top', 'It always shows your next step. If you only have a little time, do that.'],
            ['🔓', 'Chapters open in order', 'Finish the required work in a chapter and the next one opens.'],
            ['👀', 'Your work is reviewed', 'After you submit, you get a message: approved, or sent back with advice. Fix it and send it again; that is normal.'],
            ['⏰', 'Watch the deadline', 'A lesson\'s days start counting when you press Start, not before.'],
        ]],
        'curriculum.activity.show' => ['page' => 'Lesson', 'title' => 'How to do a lesson', 'auto' => true, 'steps' => [
            ['▶️', 'Press Start', 'You can read before that, but you can only tick steps and submit after you press Start.'],
            ['☑️', 'Tick each step as you finish it', 'Your place is saved, so you can stop and continue another day. It also counts for your weekly bar.'],
            ['🆘', 'Use the "Stuck?" button', 'It is beside each step. Ask for a simpler explanation, a hint, an example, or a person.'],
            ['📤', 'Submit when you are ready', 'Press "Check my work" on the submit page first: it tells you if something is missing.'],
        ]],
        'growth.index' => ['page' => 'My growth', 'title' => 'How to read your growth', 'auto' => true, 'steps' => [
            ['🛣️', 'Your road is at the top', 'Each bar is a chapter. It fills when a lesson is approved, and the next chapter opens when it is full.'],
            ['👉', 'Do the first step under "How to step up"', 'It is chosen from your own work: what came back, what is still unclear, what is next.'],
            ['🟨', 'Yellow means new', 'It is what you added in the last 30 days. Only approved work counts for skills.'],
        ]],
        'practice.index' => ['page' => 'Practice Lab', 'title' => 'How the Practice Lab works', 'auto' => true, 'steps' => [
            ['💻', 'Solve it here', 'Challenges run in your browser. There is nothing to install, and you know at once if you are right.'],
            ['🔁', 'Mistakes are fine', 'Try as many times as you like. Trying counts as a practice day.'],
            ['⭐', 'Today\'s challenge gives more', 'It is worth 50% more practice XP, only today. XP is for you and the leaderboard; it doesn\'t change your Career Capital.'],
        ]],
        'flash-review.index' => ['page' => 'Daily Review', 'title' => 'How the daily review works', 'auto' => false, 'steps' => [
            ['🧠', 'Up to three questions a day', 'They come from chapters you have already reached. It takes about a minute.'],
            ['📆', 'Right answers come back later', 'A question you miss comes back tomorrow. That is how it stays in your memory.'],
            ['📏', 'It counts', 'One review makes today a practice day for your weekly bar.'],
        ]],
        'language.index' => ['page' => 'Speak like a pro', 'title' => 'How to speak like a professional', 'auto' => true, 'steps' => [
            ['🗣️', 'A few words every day', 'Press "Practise now". Words you know come back with harder questions.'],
            ['🔑', 'Two things before each chapter project', 'Pass the key-word check, and speak the chapter\'s workplace moment once.'],
            ['📈', 'Nobody is judging your accent', 'You are rated on how clearly you explain. Compare your first recording with your latest one.'],
        ]],
        'career.index' => ['page' => 'Job Market', 'title' => 'How to use the Job Market page', 'auto' => true, 'steps' => [
            ['🎯', 'Choose your target role', 'Your score and your gaps follow the role you choose.'],
            ['📊', 'See what employers ask for', 'The list comes from real job adverts. Your bar grows when your reviewed work proves a skill.'],
            ['🔍', 'Found a job you like?', 'Paste the advert. You will see what you can already prove and what to do next.'],
        ]],
        'base-camp.index' => ['page' => 'Base Camp', 'title' => 'How Base Camp works', 'auto' => true, 'steps' => [
            ['📝', 'Take the skills check', 'About 15 minutes: typing, computer basics, maths, reading and spreadsheets. It is not an exam; it shows where we can help.'],
            ['⛺', 'Do short lessons where you need them', 'Only for the areas marked "Needs a boost". Do them beside your normal chapters.'],
            ['📏', 'It counts', 'Base Camp and typing both count as practice for your weekly bar.'],
        ]],
        'typing.index' => ['page' => 'Typing', 'title' => 'How the typing trainer works', 'auto' => false, 'steps' => [
            ['⏱', 'Take the 1-minute test', 'It shows your speed today, so you can see yourself improve.'],
            ['🎯', 'Be accurate first', 'Look at the screen, not at your hands. Speed comes later.'],
            ['📅', 'Five minutes a day', 'That is better than one hour once a week, and it counts as practice.'],
        ]],
        'standing.show' => ['page' => 'Weekly Bar', 'title' => 'How the weekly bar works', 'auto' => true, 'steps' => [
            ['📏', 'What you need each week', 'Monday to Sunday: {active} active days, {practice} practice days and at least {progress} in your curriculum.'],
            ['🔥', 'Logging in is not enough', 'A day counts when you do something: tick a step, answer a review, try a challenge, practise typing.'],
            ['⚠️', 'If you miss it', '{penalty}'],
            ['🙋', 'Had a serious reason?', 'If you were ill, had no internet or had a family problem, write to the team with Ask a Human. They can excuse your week.'],
        ]],
        'interviews.index' => ['page' => 'Mock Interviews', 'title' => 'How mock interviews work', 'auto' => true, 'steps' => [
            ['🎤', 'Practise first', 'A practice interview uses the same room but never counts. You need a microphone.'],
            ['📚', 'The real one is in your chapter', 'Start it from the interview lesson at the end of the chapter.'],
            ['🗣️', 'Answer out loud', 'Your words are written down, and you can correct mistakes before you send. There is no camera.'],
            ['🔁', 'Not passed?', 'You can try again after 24 hours, with new questions.'],
        ]],
        'rounds.index' => ['page' => 'Kickstart Rounds', 'title' => 'How Kickstart Rounds work', 'auto' => true, 'steps' => [
            ['🧪', 'If a warm-up is open, try it first', 'It is one easy problem to learn how to download, run and upload. It is never ranked.'],
            ['🏁', 'Register for a round', 'The team announces the date here. Register and choose your division.'],
            ['💻', 'Solve on your own computer', 'Use the language you like, then upload your answer and your code.'],
        ]],
        'help.index' => ['page' => 'Ask a Human', 'title' => 'How to ask for help', 'auto' => false, 'steps' => [
            ['✍️', 'Say where you are stuck', 'Write the lesson, what you tried and what happened. You get a better answer, faster.'],
            ['🔔', 'Watch the bell', 'You get a message when the team answers. The answer also shows on this page.'],
        ]],
        'ai-mentor.index' => ['page' => 'AI Mentor', 'title' => 'How to use your AI mentor', 'auto' => false, 'steps' => [
            ['💡', 'Ask for hints', 'It helps with ideas, error messages and tools. It won\'t do graded work for you.'],
            ['📍', 'Open it from your lesson', 'Then it already knows what you are working on.'],
            ['🔎', 'Check important facts', 'It is an AI and can be wrong. Never share passwords or private information.'],
        ]],
        'briefs.index' => ['page' => 'Employer Briefs', 'title' => 'How employer briefs work', 'auto' => false, 'steps' => [
            ['💼', 'Pick a brief', 'Each one is a short, real challenge from an employer, with a deadline.'],
            ['📤', 'Send your solution', 'The team chooses the best ones. Chosen work goes on your portfolio and to the employer.'],
        ]],
        'community.index' => ['page' => 'Community', 'title' => 'How the community page works', 'auto' => false, 'steps' => [
            ['👏', 'Cheer your classmates', 'See what they finished and give kudos.'],
            ['🙈', 'You choose what is shown', 'You can hide your own progress from this page at any time.'],
        ]],
        'presentations.index' => ['page' => 'Presentations', 'title' => 'How presentations work', 'auto' => false, 'steps' => [
            ['🎬', 'Gave a demo, talk or workshop?', 'Add it here with your slides, recording or repository.'],
            ['⭐', 'It adds to your score', 'The team reviews it. An approved presentation adds to your Career Capital.'],
        ]],
        'weekly-progress.index' => ['page' => 'Weekly Check-in', 'title' => 'How the weekly check-in works', 'auto' => false, 'steps' => [
            ['🗒️', 'A short report from you', 'Once a week, say what you did in four areas: Build, Brand, Interview and Collaborate.'],
            ['📏', 'It is not the weekly bar', 'The weekly bar counts your learning by itself. This check-in is your own report.'],
        ]],
        'activities.index' => ['page' => 'Activities', 'title' => 'What this page is', 'auto' => false, 'steps' => [
            ['🧾', 'Work you logged earlier', 'This is your list of extra work from before. You can look back at it here.'],
            ['📚', 'New work goes in your Curriculum', 'Open a lesson and press Submit there. That is where reviewers look.'],
        ]],
        'fees.index' => ['page' => 'My Fees', 'title' => 'How to pay a fee', 'auto' => false, 'steps' => [
            ['💳', 'Open the fee', 'You see the amount, the due date and the ways to pay.'],
            ['📄', 'Keep your receipt', 'If you pay outside the site, upload the receipt. The team checks it.'],
        ]],
        'mentorship-pod.show' => ['page' => 'My Pod', 'title' => 'What your pod is', 'auto' => false, 'steps' => [
            ['👥', 'Your small group', 'These fellows learn beside you. Write to them when you are stuck, and help them when they are.'],
        ]],
        'attendance.index' => ['page' => 'My Attendance', 'title' => 'How attendance works', 'auto' => false, 'steps' => [
            ['📷', 'Scan the QR code', 'When a session is open, a button appears on your dashboard. Scan the code when you arrive and when you leave.'],
        ]],
    ];

    /** Pages where a pop-up would interrupt something: the daily window never opens there. */
    protected const QUIET = ['curriculum.activity.show'];

    public static function for(?string $route): ?array
    {
        if (!$route || !isset(self::GUIDES[$route])) {
            return null;
        }
        $s = app(StandingService::class)->settings();
        $fee = number_format($s['fee']) . ' FCFA';
        $replace = [
            '{active}' => $s['active_days'], '{practice}' => $s['practice_days'],
            '{progress}' => $s['progress_actions'] . ' ' . ($s['progress_actions'] === 1 ? 'step' : 'steps'),
            '{penalty}' => ($s['fee_from'] > 1 ? 'The first time, you get a warning. ' : '') . ($s['fee'] > 0
                ? ($s['fee_from'] === 2 ? 'Two weeks in a row' : ($s['fee_from'] > 2 ? "{$s['fee_from']} weeks in a row" : 'Each time')) . ": a {$fee} fee, and you can't start or submit work until it is paid." : 'The team will contact you.'),
        ];
        $guide = self::GUIDES[$route];
        $guide['steps'] = array_map(fn ($st) => ['icon' => $st[0], 'title' => $st[1], 'text' => strtr($st[2], $replace)], $guide['steps']);

        return $guide + ['key' => $route];
    }

    /** The page name for the header, also on sub-pages (practice.show is still "Practice Lab"). */
    public static function pageName(?string $route): ?string
    {
        if (!$route) {
            return null;
        }
        if (isset(self::GUIDES[$route])) {
            return self::GUIDES[$route]['page'];
        }
        $section = explode('.', $route)[0] . '.';
        foreach (self::GUIDES as $key => $guide) {
            if (str_starts_with($key, $section)) {
                return $guide['page'];
            }
        }

        return null;
    }

    public static function allowsDailyWindow(?string $route): bool
    {
        return $route && isset(self::GUIDES[$route]) && !in_array($route, self::QUIET, true);
    }

    /** @return string[] */
    public static function routes(): array
    {
        return array_keys(self::GUIDES);
    }
}
