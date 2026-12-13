@php
    $screenOptions = [
        'status_home' => 'Status Home',
        'saved' => 'Saved',
        'settings' => 'Settings',
    ];

    $storedScreens = isset($popup) && $popup->screens !== null
        ? json_decode($popup->screens, true)
        : ['saved'];

    $selectedScreens = old('screens_form_submitted')
        ? (array) old('screens', [])
        : (array) $storedScreens;
@endphp

<fieldset>
    <legend>Appears on</legend>

    <input type="hidden" name="screens_form_submitted" value="1">

    @foreach ($screenOptions as $value => $label)
        <label>
            <input
                type="checkbox"
                name="screens[]"
                value="{{ $value }}"
                @checked(in_array($value, $selectedScreens, true))
            >
            {{ $label }}
        </label>
    @endforeach

    @error('screens')
        <p class="help" role="alert">{{ $message }}</p>
    @enderror

    @error('screens.*')
        <p class="help" role="alert">{{ $message }}</p>
    @enderror
</fieldset>