@props(['name', 'all', 'options', 'value' => ''])
<select class="in fil no-tomselect{{ (string) $value !== '' ? ' an' : '' }}" name="{{ $name }}" aria-label="{{ $all }}">
    <option value="">{{ $all }}</option>
    @foreach ($options as $key => $label)
        <option value="{{ $key }}" @selected((string) $value === (string) $key)>{{ $label }}</option>
    @endforeach
</select>
