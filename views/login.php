<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document</title>
</head>
<body>
    <h2>Acesso ao Sistema</h2>

<!-- O action aponta para a index dizendo o que queremos fazer. O method esconde os dados -->
<form action="index.php?acao=logar" method="POST">
    <label>E-mail:</label>
    <input type="email" name="email" required><br><br>
    
    <label>Senha:</label>
    <input type="password" name="senha" required><br><br>
    
    <button type="submit">Entrar</button>
</form>

</body>
</html>