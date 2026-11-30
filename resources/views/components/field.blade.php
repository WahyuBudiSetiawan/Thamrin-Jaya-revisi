@props(['name', 'label', 'value' => '', 'type' => 'text', 'required' => false, 'hint' => null])
@php
    static $fieldSequence = 0;
    $fieldSequence++;
    $controlId = $attributes->get('id') ?: 'field-'.$name.'-'.$fieldSequence;
    $hintId = $hint ? $controlId.'-hint' : null;
    $errorId = $controlId.'-error';
    $hasServerError = $errors->has($name);
@endphp
<label class="field" for="{{ $controlId }}"><span>{{ $label }} @if($required)<span class="required" aria-hidden="true">*</span>@endif</span>
@if($hint)<small id="{{ $hintId }}">{{ $hint }}</small>@endif
@if($type === 'textarea')<textarea id="{{ $controlId }}" name="{{ $name }}" rows="5" @required($required) @if($hintId) aria-describedby="{{ $hintId }}" @endif @if($hasServerError) aria-invalid="true" @endif data-error="{{ $errorId }}" {{ $attributes->except('id') }}>{{ old($name, $value) }}</textarea>
@else<input id="{{ $controlId }}" type="{{ $type }}" name="{{ $name }}" value="{{ $type === 'password' || $type === 'file' ? '' : old($name, $value) }}" @required($required) @if($hintId) aria-describedby="{{ $hintId }}" @endif @if($hasServerError) aria-invalid="true" @endif data-error="{{ $errorId }}" {{ $attributes->except('id') }}>@endif
<small id="{{ $errorId }}" class="field-client-error"></small>
@error($name)<small class="field-error">{{ $message }}</small>@enderror</label>