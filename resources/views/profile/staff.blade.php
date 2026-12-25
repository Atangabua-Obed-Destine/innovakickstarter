{{-- The account page of somebody from the team, a mentor or an employer: who they are and how to reach them. --}}
@extends('layouts.app')

@section('title', 'My profile')

@section('content')
@php $field = 'w-full px-4 py-2 bg-dark-800 border border-dark-700 rounded-lg text-white placeholder-dark-500 focus:ring-2 focus:ring-primary-500 focus:border-transparent'; $hires = $user->hasRole('recruiter'); @endphp
<div class="max-w-3xl mx-auto space-y-6">
    <div class="card p-6 flex flex-wrap items-center gap-5">
        <span class="w-20 h-20 rounded-full overflow-hidden bg-primary-700 text-white text-2xl font-semibold flex items-center justify-center flex-shrink-0">@if($user->avatar)<img src="{{ $user->avatar }}" alt="" class="w-full h-full object-cover">@else{{ $user->initials }}@endif</span>
        <div class="flex-1 min-w-0"><h1 class="text-2xl font-bold text-white">{{ $user->name }}</h1><p class="text-dark-400 break-words">{{ $user->email }}</p>@if($user->company_name)<p class="text-dark-300">{{ $user->company_name }}</p>@endif</div>
        @unless($edit ?? false)<a href="{{ route('profile.edit') }}" class="btn btn-secondary">Edit profile</a>@endunless
    </div>

    @if($edit ?? false)
        <form method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data" class="card p-6 space-y-4">
            @csrf @method('PATCH')
            @foreach([['name', 'Name', 'text'], ['phone', 'Phone', 'tel'], ['location', 'Town and country', 'text'], ['linkedin_url', 'LinkedIn', 'text'], ...($hires ? [['company_name', 'Company', 'text'], ['company_website', 'Company website', 'text']] : [])] as [$name, $label, $type])
                <div><label for="{{ $name }}" class="block text-sm font-medium text-dark-300 mb-1">{{ $label }}</label>
                    <input type="{{ $type }}" name="{{ $name }}" id="{{ $name }}" value="{{ old($name, $user->$name) }}" class="{{ $field }}" @required(in_array($name, ['name', 'company_name'], true))>
                    @error($name)<p class="text-red-400 text-sm mt-1">{{ $message }}</p>@enderror</div>
            @endforeach
            @if($offered ?? false)
                <div class="rounded-lg bg-dark-800/60 border border-dark-700 p-4"><input type="hidden" name="whatsapp" value="0">
                    <label class="flex items-start gap-3 text-dark-200 text-sm"><input type="checkbox" name="whatsapp" value="1" class="mt-1" @checked(old('whatsapp', $chat?->agrees()))><span><b class="text-white">Tell me on WhatsApp</b> when a fellow asks for help and nobody has answered after {{ config('whatsapp.wait') }} minutes.</span></label></div>
            @endif
            <div><label for="bio" class="block text-sm font-medium text-dark-300 mb-1">About</label><textarea name="bio" id="bio" rows="4" class="{{ $field }}">{{ old('bio', $user->bio) }}</textarea>@error('bio')<p class="text-red-400 text-sm mt-1">{{ $message }}</p>@enderror</div>
            <div><label for="avatar" class="block text-sm font-medium text-dark-300 mb-1">Photo</label><input type="file" name="avatar" id="avatar" accept="image/jpeg,image/png,image/webp" class="text-dark-300 text-sm">@error('avatar')<p class="text-red-400 text-sm mt-1">{{ $message }}</p>@enderror</div>
            <div class="flex gap-3 justify-end pt-2"><a href="{{ route('profile.show') }}" class="btn btn-secondary">Cancel</a><button type="submit" class="btn btn-primary">Save Changes</button></div>
        </form>
    @else
        <dl class="card p-6 grid sm:grid-cols-2 gap-4">
            @foreach(array_filter(['Phone' => $user->phone, 'Town and country' => $user->location, 'LinkedIn' => $user->linkedin_url, 'Company website' => $hires ? $user->company_website : null, 'Here since' => $user->created_at->format('F Y'), 'About' => $user->bio]) as $label => $value)
                <div class="{{ $label === 'About' ? 'sm:col-span-2' : '' }}"><dt class="text-dark-500 text-sm">{{ $label }}</dt><dd class="text-dark-200 whitespace-pre-line break-words">{{ $value }}</dd></div>
            @endforeach
        </dl>
    @endif
</div>
@endsection
