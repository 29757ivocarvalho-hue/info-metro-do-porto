<?php
// Public deployment switches only. NEVER enter credentials in this file.
return [
    'enabled' => false,
    // Keep false until verify-host.php passes on the target HTTPS domain.
    'http_protection_verified' => false,
    'private_dir' => __DIR__ . '/.metro-private',
    // On hosting that permits it, use an absolute private path outside DOCUMENT_ROOT.
];
