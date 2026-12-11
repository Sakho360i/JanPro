<?php

/*
| Protection contre les scans automatisés (robots, agents IA qui cherchent des failles).
| Un visiteur normal n'ouvre jamais ces adresses : celui qui les essaie est un robot.
*/
return [
    // Adresses typiques de sondes (WordPress, fichiers de config, outils d'admin…). Expressions régulières sur le chemin.
    'probe_patterns' => [
        '#(^|/)\.(env|git|svn|hg|ht|DS_Store|aws|ssh|docker|vscode|idea)#i',
        '#^/?(wp-|wordpress|xmlrpc\.php)#i',
        '#^/?(phpmyadmin|pma|myadmin|adminer|phpinfo|server-status|server-info|cgi-bin|actuator|solr|jenkins|manager/html|boaform|hnap1)#i',
        '#^/?(vendor|storage|database|bootstrap|config|resources|routes|tests|node_modules)/#i',
        '#\.(php\d?|phtml|asp|aspx|jsp|cgi|pl|sql|bak|old|orig|swp|zip|tar|gz|7z|rar|log|ini|conf|yml|yaml|sh)$#i',
        '#(composer\.(json|lock)|package(-lock)?\.json|artisan|Dockerfile|render\.yaml|web\.config)$#i',
        '#(\.\./|%2e%2e|/etc/passwd|win\.ini|<script|union\s+select|sleep\(|benchmark\()#i',
    ],
    // Seul fichier PHP public légitime.
    'allowed_php' => ['/index.php'],

    // Au-delà de ce nombre de sondes en 10 minutes, l'adresse IP est bloquée.
    'probes_before_ban' => 10,
    'ban_minutes' => 15,

    // Limites de débit sur toute l'application (requêtes par minute).
    'rate' => [
        'user' => 240,   // par compte connecté
        'guest' => 120,  // par adresse IP sans compte (beaucoup de parents partagent une IP mobile)
    ],
];
