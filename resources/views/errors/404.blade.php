@include('errors.layout', [
    'title'        => __('Page introuvable'),
    'badge'        => __('Ressource introuvable · 404'),
    'badgeBg'      => '#e0f2fe',
    'badgeColor'   => '#075985',
    'illustration' => asset('images/error-404.png'),
    'message'      => __('La page ou le dossier que vous recherchez n’existe pas, a été déplacé ou a été supprimé.'),
])
