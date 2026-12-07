{{-- Asks staff to add their passport photo and gender until both are on their profile. --}}
@php($missing=array_keys(array_filter(['passport photograph'=>!$user->photo_path,'gender'=>!$user->gender])))
@if($missing)<div class="notice profile-reminder" role="note"><strong>Please complete your profile.</strong> Add your {{ implode(' and ',$missing) }} so your records are complete. <a href="/profile">Update my profile</a></div>@endif
