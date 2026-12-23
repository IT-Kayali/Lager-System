<tr>
    <td class="statistics-branch-rank">{{ $rank }}</td>
    <td>
        @if ($row['product_id'])
            <a class="statistics-table-link" href="{{ route('products.show', $row['product_id']) }}">{{ $row['product_name'] }}</a>
        @else
            {{ $row['product_name'] }}
        @endif
    </td>
    <td class="statistics-branch-quantity">{{ \App\Support\GermanNumber::quantity($row['quantity']) }} <small>{{ $row['unit_label'] }}</small></td>
    <td>{{ $row['withdrawals'] }}</td>
</tr>
