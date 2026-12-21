@include('errors.layout', [
    'title'        => __('Erreur technique'),
    'badge'        => __('Incident serveur · 500'),
    'badgeBg'      => '#fee2e2',
    'badgeColor'   => '#991b1b',
    'illustration' => asset('images/error-500.png'),
    'message'      => __('Une erreur interne est survenue lors du traitement de votre demande. Veuillez réessayer dans quelques instants.'),
])
