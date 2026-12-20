@props(['url'])
{{-- Logo van TBV-TripleB, gelijk in de mails van de site en de app --}}
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
<img src="https://tbv-tripleb.nl/storage/assets/TripleB_white.png" class="logo" alt="{{ trim(strip_tags($slot)) ?: 'TBV-TripleB' }}">
</a>
</td>
</tr>
