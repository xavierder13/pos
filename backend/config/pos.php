<?php

// Point-of-sale settings until a Store Settings module exists (roadmap: "store settings").
// PH defaults (pos-domain → ph-compliance.md). Rates in basis points: 1200 = 12 %.
return [
    'vat_rate_bp' => 1200,          // VAT-inclusive prices

    // Statutory discounts: a percentage off the eligible (sc_pwd_eligible) lines, VAT removed first
    // when vat_exempt. Configurable, not hard-coded (other laws: athletes, solo parents, to confirm).
    'statutory_discounts' => [
        'senior' => ['label' => 'Senior citizen', 'rate_bp' => 2000, 'vat_exempt' => true],
        'pwd' => ['label' => 'Person with disability', 'rate_bp' => 2000, 'vat_exempt' => true],
    ],

    'payment_methods' => ['cash', 'card', 'ewallet'],
];
