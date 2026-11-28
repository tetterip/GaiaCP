<?php

namespace Plugins\Cpanel;

use RuntimeException;

/** WHM or cPanel refused WP Toolkit's API to the session's user (HTTP 401 / 403): WhmClient::wpToolkit() tries the other way. */
class WpToolkitDenied extends RuntimeException {}
