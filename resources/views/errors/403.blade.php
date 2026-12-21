@include('errors.layout', [
    'title'        => __('Accès non autorisé'),
    'badge'        => __('Permission requise · 403'),
    'badgeBg'      => '#fef3c7',
    'badgeColor'   => '#92400e',
    'illustration' => asset('images/no-permission.png'),
    'message'      => __('Votre profil ne dispose pas des autorisations nécessaires pour consulter cette page ou cette ressource.'),
])
