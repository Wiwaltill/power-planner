<?php
header('X-Robots-Tag: noindex, nofollow');
// Retired endpoint, including installations updated without deleting old files.
http_response_code(404);
exit('Seite nicht gefunden.');
