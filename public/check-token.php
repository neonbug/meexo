<?php
// Session cookie has a different name on each site, but XSRF-TOKEN is only set along with it and expires at the same time.
echo json_encode(array_key_exists('XSRF-TOKEN', $_COOKIE));
