<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$password=$argv[1]??'';
if(strlen($password)<12){fwrite(STDERR,"Informe uma senha com pelo menos 12 caracteres.\n");exit(1);}
echo password_hash($password,PASSWORD_ARGON2ID).PHP_EOL;
