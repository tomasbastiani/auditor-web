<?php

/*
| Catálogo por defecto de tipos de hallazgo. Cada agencia nueva recibe una copia editable.
| hours = [min, max]. impact y effort de 1 a 5.
*/

return [
    'seo.missing_meta_description' => [
        'dimension' => 'seo', 'impact' => 4, 'effort' => 1, 'hours' => [0.5, 1],
        'title' => 'Google no tiene una descripción de tu página para mostrar',
        'explanation' => 'Cuando alguien te busca, Google muestra un texto improvisado debajo del título. Una buena descripción aumenta la cantidad de personas que hacen clic.',
        'fix' => 'Agregar una meta description de 50 a 160 caracteres que explique la propuesta de valor e invite a hacer clic.',
    ],
    'perf.unoptimized_images' => [
        'dimension' => 'performance', 'impact' => 5, 'effort' => 2, 'hours' => [3, 8],
        'title' => 'Las imágenes hacen que tu sitio cargue lento en celulares',
        'explanation' => 'Las imágenes pesan más de lo necesario. En celulares con datos móviles la página tarda en aparecer y parte de las visitas se va antes de verla.',
        'fix' => 'Comprimir las imágenes, servirlas en el tamaño en que se muestran y usar formatos modernos como WebP o AVIF.',
    ],
    'security.missing_hsts' => [
        'dimension' => 'security', 'impact' => 3, 'effort' => 1, 'hours' => [0.5, 1],
        'title' => 'El sitio no obliga a usar conexión segura',
        'explanation' => 'El navegador no recibe la instrucción de usar siempre HTTPS, lo que deja una puerta abierta a que alguien intercepte la conexión en redes públicas.',
        'fix' => 'Agregar el header Strict-Transport-Security (HSTS) con una duración de al menos 6 meses.',
    ],
    'a11y.color_contrast' => [
        'dimension' => 'accessibility', 'impact' => 3, 'effort' => 2, 'hours' => [2, 6],
        'title' => 'Algunos textos son difíciles de leer',
        'explanation' => 'Hay textos con poco contraste respecto del fondo. Cuesta leerlos al sol, en pantallas de baja calidad o para personas con baja visión.',
        'fix' => 'Ajustar los colores de texto y fondo para alcanzar una relación de contraste de al menos 4.5:1 (3:1 en textos grandes).',
    ],
    'marketing.no_analytics' => [
        'dimension' => 'marketing', 'impact' => 4, 'effort' => 1, 'hours' => [1, 2],
        'title' => 'No estás midiendo cuántas visitas tenés ni de dónde vienen',
        'explanation' => 'No se detectó ninguna herramienta de analítica. Sin datos no se puede saber qué campañas funcionan ni dónde se pierden los clientes.',
        'fix' => 'Instalar Google Analytics 4 (idealmente a través de Google Tag Manager) y configurar los objetivos de conversión principales.',
    ],
];
