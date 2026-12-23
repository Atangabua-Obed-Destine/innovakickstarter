<?php

namespace App\Http\Controllers\Fellow;

use App\Http\Controllers\Controller;
use App\Models\AttendanceSession;
use App\Models\AttendanceRecord;
use Illuminate\Http\Request;

class AttendanceController extends Controller
{
    public function index(Request $request)
    {
        $records = AttendanceRecord::with('session')->where('fellow_id', $request->user()->id)->get()
            ->filter(fn ($r) => $r->session?->date)->sortByDesc(fn ($r) => $r->session->date)->values();

        return view('fellow.attendance.index', [
            'months' => $records->groupBy(fn ($r) => $r->session->date->format('Y-m')),
            'counts' => $records->countBy('status'),
            'total' => $records->count(),
        ]);
    }

    public function clockIn(Request $request)
    {
        $request->validate([
            'token' => 'required|string',
        ]);

        $session = AttendanceSession::where('status', 'active')
            ->where('token', $request->token)
            ->first();

        if (!$session) {
            return back()->with('error', 'That code is not valid any more. Scan the one on the screen now.');
        }

        // Check if already clocked in
        $existingRecord = AttendanceRecord::where('session_id', $session->id)
            ->where('fellow_id', $request->user()->id)
            ->first();

        if ($existingRecord) {
            return back()->with('error', 'You are clocked in already.');
        }

        AttendanceRecord::create([
            'session_id' => $session->id,
            'fellow_id' => $request->user()->id,
            'clock_in_time' => now(),
            'status' => 'present',
        ]);

        return back()->with('success', 'You are clocked in. Have a good day.');
    }

    public function clockOut(Request $request)
    {
        $request->validate([
            'token' => 'required|string',
        ]);

        $session = AttendanceSession::where('status', 'active')
            ->where('token', $request->token)
            ->first();

        if (!$session) {
            return back()->with('error', 'That code is not valid any more. Scan the one on the screen now.');
        }

        $record = AttendanceRecord::where('session_id', $session->id)
            ->where('fellow_id', $request->user()->id)
            ->first();

        if (!$record) {
            return back()->with('error', 'You did not clock in today, so you cannot clock out.');
        }

        if ($record->clock_out_time) {
            return back()->with('error', 'You clocked out already.');
        }

        $record->update([
            'clock_out_time' => now(),
        ]);

        return back()->with('success', 'You are clocked out. See you next time.');
    }
}
