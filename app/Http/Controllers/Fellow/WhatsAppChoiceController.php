<?php

namespace App\Http\Controllers\Fellow;

use App\Http\Controllers\Controller;
use App\Services\FellowPromptService;
use App\Services\WhatsApp\Notices;
use App\Support\WhatsApp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** "Your notices on WhatsApp?": the window on the first page asks once. The answer can be changed in the profile. */
class WhatsAppChoiceController extends Controller
{
    public function store(Request $request, Notices $notices, FellowPromptService $prompts): RedirectResponse
    {
        abort_if($request->session()->has('impersonate_original_id'), 403, 'Only the fellow can answer this.');
        $user = $request->user();
        if ($request->input('answer') !== 'yes') {
            $prompts->answered($user, 'whatsapp');

            return back()->with('success', 'No messages on WhatsApp. You can change this in your profile.');
        }
        if (!Notices::offered()) { // switched off while the window was open: the question comes again when it is on
            return back()->with('info', 'WhatsApp is switched off at the moment. We ask you again later; your news is here in the portal.');
        }
        $data = $request->validateWithBag('whatsapp', ['phone' => ['required', 'string', 'max:20', fn ($a, $v, $fail) => WhatsApp::digits($v) ? null : $fail('This is not a mobile number. Example: 6 77 12 34 56.')]],
            ['phone.required' => 'Write your WhatsApp number.', 'phone.max' => 'Write one number only, for example 6 77 12 34 56.']);
        $user->update(['phone' => $data['phone']]);
        $notices->agree($user, 'window', $request->boolean('evening'));
        $prompts->answered($user, 'whatsapp');

        return back()->with('success', 'Good. Your notices come on WhatsApp from now on. You can change this in your profile.');
    }
}
