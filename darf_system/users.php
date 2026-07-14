<?php
/**
 * Sistema de Cálculo de DARF para Day Trade
 * Administração de usuários (apenas admin)
 */

session_start();
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/Database.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: dashboard.php');
    exit;
}

$userId = $_SESSION['user_id'];
$db = getDB();
$message = '';
$error = '';

// Cria novo usuário
if (isset($_POST['create_user'])) {
    $name = $_POST['name'] ?? '';
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    $role = $_POST['role'] ?? 'user';

    if (empty($name) || empty($email) || empty($password)) {
        $error = 'Preencha todos os campos obrigatórios';
    } else {
        try {
            $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                $error = 'E-mail já cadastrado';
            } else {
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $db->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, ?)");
                $stmt->execute([$name, $email, $hashedPassword, $role]);
                $message = 'Usuário criado com sucesso!';
            }
        } catch (PDOException $e) {
            $error = 'Erro ao criar usuário';
        }
    }
}

// Exclui usuário
if (isset($_POST['delete_user'])) {
    $deleteId = (int)$_POST['user_id'];
    if ($deleteId === $userId) {
        $error = 'Você não pode excluir sua própria conta';
    } else {
        $stmt = $db->prepare("DELETE FROM users WHERE id = ?");
        $stmt->execute([$deleteId]);
        $message = 'Usuário excluído com sucesso!';
    }
}

// Busca todos os usuários
$stmt = $db->query("SELECT * FROM users ORDER BY created_at DESC");
$users = $stmt->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<div class="container">
    <h1 style="margin-bottom: 2rem;">Administração de Usuários</h1>

    <?php if ($message): ?>
        <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <!-- Criar Novo Usuário -->
    <div class="card" style="margin-bottom: 1.5rem;">
        <div class="card-header">
            <h3 class="card-title">Novo Usuário</h3>
        </div>
        <form method="POST" style="display: flex; gap: 1rem; align-items: flex-end; flex-wrap: wrap;">
            <div class="form-group" style="flex: 2; min-width: 200px;">
                <label for="name">Nome</label>
                <input type="text" id="name" name="name" class="form-control" required>
            </div>

            <div class="form-group" style="flex: 2; min-width: 200px;">
                <label for="email">E-mail</label>
                <input type="email" id="email" name="email" class="form-control" required>
            </div>

            <div class="form-group" style="flex: 1; min-width: 150px;">
                <label for="password">Senha</label>
                <input type="password" id="password" name="password" class="form-control" required minlength="6">
            </div>

            <div class="form-group" style="flex: 1; min-width: 120px;">
                <label for="role">Tipo</label>
                <select id="role" name="role" class="form-control">
                    <option value="user">Usuário</option>
                    <option value="admin">Admin</option>
                </select>
            </div>

            <button type="submit" name="create_user" class="btn btn-success">Criar</button>
        </form>
    </div>

    <!-- Lista de Usuários -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Usuários Cadastrados (<?= count($users) ?>)</h3>
        </div>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nome</th>
                        <th>E-mail</th>
                        <th>Tipo</th>
                        <th>Criado em</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $u): ?>
                        <tr>
                            <td><?= $u['id'] ?></td>
                            <td><?= htmlspecialchars($u['name']) ?></td>
                            <td><?= htmlspecialchars($u['email']) ?></td>
                            <td>
                                <span class="badge badge-<?= $u['role'] === 'admin' ? 'danger' : 'info' ?>">
                                    <?= ucfirst($u['role']) ?>
                                </span>
                            </td>
                            <td><?= date('d/m/Y H:i', strtotime($u['created_at'])) ?></td>
                            <td>
                                <?php if ($u['id'] !== $userId): ?>
                                    <form method="POST" style="display: inline;" 
                                          onsubmit="return confirm('Tem certeza que deseja excluir este usuário?')">
                                        <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                        <button type="submit" name="delete_user" class="btn btn-danger" 
                                                style="padding: 0.25rem 0.5rem; font-size: 0.85rem;">Excluir</button>
                                    </form>
                                <?php else: ?>
                                    <span style="color: #7f8c8d; font-size: 0.85rem;">(você)</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
