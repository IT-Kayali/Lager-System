<?php

return [
    // The ERP enforces script-src 'self' without unsafe-eval.
    // Use Livewire's CSP-compatible Alpine evaluator.
    'csp_safe' => true,
];
