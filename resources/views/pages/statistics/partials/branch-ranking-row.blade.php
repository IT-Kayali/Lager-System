<tr>
    <td><span class="rkz"><span class="rk num">{{ $rank }}</span>@if ($row['product_id'])<a class="ul" data-row-link href="{{ route('products.show', $row['product_id']) }}">{{ $row['product_name'] }}</a>@else{{ $row['product_name'] }}@endif</span></td>
    <td class="right num nowrap">{{ \App\Support\GermanNumber::quantity($row['quantity']) }} {{ $row['unit_label'] }}</td>
    <td class="right num">{{ $row['withdrawals'] }}</td>
</tr>
