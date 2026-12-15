<?php
// Fallback for servers without mod_rewrite: send visitors to the application.
header('Location: public/', true, 302);
