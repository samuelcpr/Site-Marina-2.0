<?php
header('Content-Type: text/plain; charset=utf-8');

echo "Deploy preparado para hospedagem compartilhada.

";
echo "Passos recomendados:
";
echo "1. Extraia este pacote dentro de public_html.
";
echo "2. Verifique se o arquivo .env ficou na raiz do projeto.
";
echo "3. Execute composer install --no-dev --optimize-autoloader.
";
echo "4. Execute php artisan key:generate --force apenas se APP_KEY estiver vazio.
";
echo "5. Execute php artisan migrate --force.
";
echo "6. Garanta permissão de escrita em storage e bootstrap/cache.
";
echo "7. Acesse http://placegourmetmassas.com.br.
";