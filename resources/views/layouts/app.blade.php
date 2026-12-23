{{-- Every signed-in page. Fellows get the portal; the team, recruiters and clients keep the staff frame. --}}
@include(\App\Support\Portal::frames(auth()->user(), request()) ? 'layouts.portal' : 'layouts.staff')
