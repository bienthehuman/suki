@php
    /** @var list<array{id: int, code: string, name: string, rows: list<array{sku: string, name: string, unit: string, available: int, reorder_point: int}>}> $warehouses */
    /** @var int $shown */
    /** @var string $url */
    // A pipe would end the table cell.
    $cell = fn (string $text): string => str_replace('|', '\\|', $text);
@endphp
<x-mail::message>
# Low stock

These products have less available than their reorder point. Available is on hand less what open orders have reserved.

@foreach ($warehouses as $warehouse)
## {{ $warehouse['name'] }} ({{ $warehouse['code'] }})

<x-mail::table>
| SKU | Product | Available | Reorder point |
|:----|:--------|----------:|--------------:|
@foreach (array_slice($warehouse['rows'], 0, $shown) as $row)
| {{ $cell($row['sku']) }} | {{ $cell($row['name']) }} | {{ $row['available'] }} {{ $row['unit'] }} | {{ $row['reorder_point'] }} |
@endforeach
</x-mail::table>

@if (count($warehouse['rows']) > $shown)
And {{ count($warehouse['rows']) - $shown }} more in {{ $warehouse['code'] }}.

@endif
@endforeach
<x-mail::button :url="$url">
See low stock
</x-mail::button>

You get this each morning while something is low.
</x-mail::message>
