@php
    $tone = ['pending' => 'secondary', 'packed' => 'info', 'out_for_delivery' => 'primary', 'delivered' => 'success', 'failed' => 'danger', 'cancelled' => 'dark'][$status] ?? 'secondary';
@endphp
<span class="badge bg-{{ $tone }} text-{{ $tone }}-fg">{{ \Botble\RushCare\Models\Delivery::label($status) }}</span>
