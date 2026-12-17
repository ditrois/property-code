<?php

// The catalogue-only preview registers only public web routes.
foreach (require __DIR__.'/catalogue-sections.php' as $register) {
    $register();
}
