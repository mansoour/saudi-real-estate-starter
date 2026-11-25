{{-- The country picker for a thread prefix (inside an Alpine template, so it is only sent when the category asks for a country). --}}
<x-country-select name="prefix" id="prefix" :value="old('prefix')" />
