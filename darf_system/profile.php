<?php
session_start();
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/Database.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$userId = $_SESSION['user_id'];
$db = getDB();
$message = '';
$error = '';

// Atualiza perfil
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = $_POST['name'] ?? '';
    $email = $_POST['email'] ?? '';
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if (empty($name) || empty($email)) {
        $error = 'Nome e e-mail são obrigatórios';
    } else {
        try {
            // Verifica se email já existe para outro usuário
            $stmt = $db->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
            $stmt->execute([$email, $userId]);
            if ($stmt->fetch()) {
                $error = 'Este e-mail já está em uso por outro usuário';
            } else {
                // Atualiza dados
                if (!empty($newPassword)) {
                    if ($newPassword !== $confirmPassword) {
                        $error = 'As senhas não coincidem';
                    } elseif (strlen($newPassword) < 6) {
                        $error = 'A senha deve ter pelo menos 6 caracteres';
                    } else {
                        $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
                        $stmt = $db->prepare("UPDATE users SET name = ?, email = ?, password = ? WHERE id = ?");
                        $stmt->execute([$name, $email, $hashedPassword, $userId]);
                        $_SESSION['user_name'] = $name;
                        $_SESSION['user_email'] = $email;
                        $message = 'Perfil atualizado com sucesso!';
                    }
                } else {
                    $stmt = $db->prepare("UPDATE users SET name = ?, email = ? WHERE id = ?");
                    $stmt->execute([$name, $email, $userId]);
                    $_SESSION['user_name'] = $name;
                    $_SESSION['user_email'] = $email;
                    $message = 'Perfil atualizado com sucesso!';
                }
            }
        } catch (PDOException $e) {
            $error = 'Erro ao atualizar perfil';
        }
    }
}

// Busca dados do usuário
$stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch();

include __DIR__ . '/includes/header.php';
?>

<div class="container">
    <div class="login-container" style="max-width: 500px; margin: 2rem auto;">
        <h1 style="margin-bottom: 1.5rem; text-align: center;">Meu Perfil</h1>

        <?php if ($message): ?>
            <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <div class="card">
            <form method="POST">
                <div class="form-group">
                    <label for="name">Nome</label>
                    <input type="text" id="name" name="name" class="form-control" 
                           value="<?= htmlspecialchars($user['name']) ?>" required>
                </div>

                <div class="form-group">
                    <label for="email">E-mail</label>
                    <input type="email" id="email" name="email" class="form-control" 
                           value="<?= htmlspecialchars($user['email']) ?>" required>
                </div>

                <hr style="margin: 1.5rem 0;">

                <div class="form-group">
                    <label for="new_password">Nova Senha (deixe em branco para manter a atual)</label>
                    <input type="password" id="new_password" name="new_password" class="form-control">
                </div>

                <div class="form-group">
                    <label for="confirm_password">Confirmar Nova Senha</label>
                    <input type="password" id="confirm_password" name="confirm_password" class="form-control">
                </div>

                <button type="submit" class="btn btn-primary" style="width: 100%;">Atualizar Perfil</button>
            </form>
        </div>

        <div class="card" style="margin-top: 1.5rem;">
            <div class="card-header">
                <h3 class="card-title">Informações da Conta</h3>
            </div>
            <p><strong>Tipo de Conta:</strong> <?= ucfirst($user['role']) ?></p>
            <p><strong>Criado em:</strong> <?= date('d/m/Y H:i', strtotime($user['created_at'])) ?></p>
            <p><strong>Última atualização:</strong> <?= date('d/m/Y H:i', strtotime($user['updated_at'])) ?></p>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
