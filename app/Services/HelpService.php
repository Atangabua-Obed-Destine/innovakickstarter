<?php

namespace App\Services;

use App\Models\HelpRequest;
use App\Models\Notification;
use App\Models\User;
use App\Services\Bubble\Bubble;
use Illuminate\Support\Str;

/** "Ask a person": the team answers, the fellow says whether it helped. */
class HelpService
{
    public function __construct(protected PushService $push, protected WhatsApp\Notices $whatsapp) {}

    /** The answer goes to the bell, to the bubble and to the fellow's phone; to WhatsApp if they agreed and have not read it by then. */
    public function answer(HelpRequest $help, User $admin, string $answer): void
    {
        $help->update(['answer' => $answer, 'status' => 'answered', 'answered_by' => $admin->id, 'answered_at' => now()]);
        $note = Notification::send($help->fellow, Notification::TYPE_NEW_MESSAGE, '🙋 The team answered your question',
            Str::limit($answer, 200), ['action_url' => route('help.index'), 'action_label' => 'Read the answer', 'data' => ['help_id' => $help->id]]);
        $this->push->send($help->fellow, 'The team answered your question', Str::limit($answer, 120), route('help.index'), 'help-' . $help->id);
        $this->whatsapp->follow($note, 'answer', [$help->created_at->format('j F')], ['subject' => "answer:{$help->id}", 'rich' => "The I-NNOVA team has answered your question:\n\n" . Str::limit($answer, 3000)]);
    }

    /** "That helps": the person who answered hears it. */
    public function thank(HelpRequest $help): void
    {
        if ($help->answerer) {
            Notification::send($help->answerer, Notification::TYPE_ACHIEVEMENT, Bubble::first($help->fellow?->name, 'A fellow') . ' says thank you', 'Your answer helped: "' . Str::limit($help->question, 90) . '"',
                ['action_url' => route('admin.fellows.show', $help->fellow_id), 'action_label' => 'Open']);
        }
    }
}
