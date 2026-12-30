<?php

app()->booted(function (): void {
    theme_option()
        ->setSection([
            'title' => __('Store details'),
            'id' => 'opt-text-subsection-rushcare-store',
            'subsection' => true,
            'icon' => 'ti ti-building-store',
            'priority' => 0,
            'description' => __('Store name, contacts, licence and delivery promise used across the storefront.'),
        ]);

    theme_option()
        ->setField([
            'id' => 'rc_name',
            'section_id' => 'opt-text-subsection-rushcare-store',
            'type' => 'text',
            'label' => __('Store name'),
            'helper' => __('Shown in the header, footer and emails.'),
            'attributes' => [
                'name' => 'rc_name',
                'value' => null,
                'options' => ['class' => 'form-control'],
            ],
        ])
        ->setField([
            'id' => 'rc_delivery_promise',
            'section_id' => 'opt-text-subsection-rushcare-store',
            'type' => 'text',
            'label' => __('Delivery promise'),
            'helper' => __('Short line in the top bar, e.g. "Same-day delivery in Kampala". Only promise what riders can do.'),
            'attributes' => [
                'name' => 'rc_delivery_promise',
                'value' => null,
                'options' => ['class' => 'form-control'],
            ],
        ])
        ->setField([
            'id' => 'rc_delivery_area',
            'section_id' => 'opt-text-subsection-rushcare-store',
            'type' => 'text',
            'label' => __('Delivery area'),
            'helper' => __('Where you deliver, e.g. "Kampala and Wakiso".'),
            'attributes' => [
                'name' => 'rc_delivery_area',
                'value' => null,
                'options' => ['class' => 'form-control'],
            ],
        ])
        ->setField([
            'id' => 'rc_free_delivery_from',
            'section_id' => 'opt-text-subsection-rushcare-store',
            'type' => 'text',
            'label' => __('Free delivery from (UGX)'),
            'helper' => __('Leave empty if there is no free delivery. Must match the shipping rule in Ecommerce → Shipping.'),
            'attributes' => [
                'name' => 'rc_free_delivery_from',
                'value' => null,
                'options' => ['class' => 'form-control'],
            ],
        ])
        ->setField([
            'id' => 'rc_phone',
            'section_id' => 'opt-text-subsection-rushcare-store',
            'type' => 'text',
            'label' => __('Phone'),
            'helper' => __('Customer care number.'),
            'attributes' => [
                'name' => 'rc_phone',
                'value' => null,
                'options' => ['class' => 'form-control'],
            ],
        ])
        ->setField([
            'id' => 'rc_whatsapp',
            'section_id' => 'opt-text-subsection-rushcare-store',
            'type' => 'text',
            'label' => __('WhatsApp number'),
            'helper' => __('International format, e.g. 2567XXXXXXXX. Used for prescription and order help.'),
            'attributes' => [
                'name' => 'rc_whatsapp',
                'value' => null,
                'options' => ['class' => 'form-control'],
            ],
        ])
        ->setField([
            'id' => 'rc_email',
            'section_id' => 'opt-text-subsection-rushcare-store',
            'type' => 'text',
            'label' => __('Email'),
            'attributes' => [
                'name' => 'rc_email',
                'value' => null,
                'options' => ['class' => 'form-control'],
            ],
        ])
        ->setField([
            'id' => 'rc_address',
            'section_id' => 'opt-text-subsection-rushcare-store',
            'type' => 'text',
            'label' => __('Pharmacy address'),
            'attributes' => [
                'name' => 'rc_address',
                'value' => null,
                'options' => ['class' => 'form-control'],
            ],
        ])
        ->setField([
            'id' => 'rc_licence',
            'section_id' => 'opt-text-subsection-rushcare-store',
            'type' => 'text',
            'label' => __('Pharmacy licence number'),
            'helper' => __('NDA premises licence. Shown in the footer so customers can trust the shop.'),
            'attributes' => [
                'name' => 'rc_licence',
                'value' => null,
                'options' => ['class' => 'form-control'],
            ],
        ])
        ->setField([
            'id' => 'rc_pharmacist',
            'section_id' => 'opt-text-subsection-rushcare-store',
            'type' => 'text',
            'label' => __('Pharmacist in charge'),
            'helper' => __('Full name of the supervising pharmacist, shown in the footer.'),
            'attributes' => [
                'name' => 'rc_pharmacist',
                'value' => null,
                'options' => ['class' => 'form-control'],
            ],
        ])
        ->setField([
            'id' => 'rc_psu_reg',
            'section_id' => 'opt-text-subsection-rushcare-store',
            'type' => 'text',
            'label' => __('PSU registration number'),
            'helper' => __('The pharmacist\'s Pharmaceutical Society of Uganda number, shown in the footer. Leave empty until you have it.'),
            'attributes' => [
                'name' => 'rc_psu_reg',
                'value' => null,
                'options' => ['class' => 'form-control'],
            ],
        ])
        ->setField([
            'id' => 'rc_hours',
            'section_id' => 'opt-text-subsection-rushcare-store',
            'type' => 'text',
            'label' => __('Opening hours'),
            'helper' => __('e.g. "Mon–Sat 08:00–22:00, Sun 10:00–18:00".'),
            'attributes' => [
                'name' => 'rc_hours',
                'value' => null,
                'options' => ['class' => 'form-control'],
            ],
        ]);
});
