<?php

echo password_hash('Admin@123', PASSWORD_BCRYPT);

// Execute: php banco/gerar_senha.php > hash.txt
// Copie o resultado para o INSERT do admin no SQL