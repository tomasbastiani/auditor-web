<?php

// Textos del informe en PDF (la interfaz web tiene los suyos en el frontend)
return [
    'dimensions' => [
        'overall' => 'General',
        'performance' => 'Velocidad',
        'seo' => 'SEO',
        'accessibility' => 'Accesibilidad',
        'security' => 'Seguridad',
        'ux' => 'Experiencia de uso (UX)',
        'content' => 'Contenido',
        'marketing' => 'Marketing',
        'tech' => 'Tecnologías',
    ],
    'severity' => ['critical' => 'Crítico', 'high' => 'Alto', 'medium' => 'Medio', 'low' => 'Bajo'],
    'impact' => [1 => 'Muy bajo', 2 => 'Bajo', 3 => 'Medio', 4 => 'Alto', 5 => 'Muy alto'],
    'effort' => [1 => 'Muy fácil', 2 => 'Fácil', 3 => 'Media', 4 => 'Difícil', 5 => 'Muy difícil'],
    'currency_symbols' => ['USD' => 'US$', 'ARS' => '$', 'EUR' => '€', 'UYU' => '$U', 'CLP' => 'CLP$', 'MXN' => 'MX$', 'BRL' => 'R$', 'COP' => 'COL$', 'PEN' => 'S/'],
];
