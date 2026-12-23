@php $why = $exception->getMessage(); $own = $why !== '' && !preg_match('/unauthorized|forbidden|do not have permission|required (roles|permissions)/i', $why); @endphp
@include('errors.page', ['head' => 'This page is not open to you', 'say' => $own ? $why : 'It belongs to somebody else, or it is closed for now. If you think that is wrong, write to the team in "Ask a person".'])
