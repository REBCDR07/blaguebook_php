<?php
require_once 'config/database.php';

if (!isLoggedIn()) {
    redirect('login.php');
}

$user = getCurrentUser($pdo);
$message = '';

// Gestion de l'upload de photo de profil
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['photo_profil'])) {
    $uploadDir = 'uploads/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }
    
    $file = $_FILES['photo_profil'];
    if ($file['error'] === 0) {
        $allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];
        if (in_array($file['type'], $allowedTypes)) {
            $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
            $newFileName = 'profile_' . $_SESSION['user_id'] . '_' . time() . '.' . $extension;
            
            if (move_uploaded_file($file['tmp_name'], $uploadDir . $newFileName)) {
                $stmt = $pdo->prepare("UPDATE users SET photo_profil = ? WHERE id = ?");
                $stmt->execute([$newFileName, $_SESSION['user_id']]);
                $message = 'Photo de profil mise à jour avec succès !';
                $user['photo_profil'] = $newFileName;
            } else {
                $message = 'Erreur lors du téléchargement de l\'image';
            }
        } else {
            $message = 'Format d\'image non supporté. Utilisez JPG, PNG ou GIF.';
        }
    }
}

// Récupérer les statistiques de l'utilisateur
$stmt = $pdo->prepare("
    SELECT 
        COUNT(DISTINCT p.id) as nb_publications,
        COUNT(DISTINCT c.id) as nb_commentaires,
        COUNT(DISTINCT r.id) as nb_reactions_donnees
    FROM users u
    LEFT JOIN publications p ON u.id = p.user_id
    LEFT JOIN commentaires c ON u.id = c.user_id
    LEFT JOIN reactions r ON u.id = r.user_id
    WHERE u.id = ?
    GROUP BY u.id
");
$stmt->execute([$_SESSION['user_id']]);
$stats = $stmt->fetch() ?: ['nb_publications' => 0, 'nb_commentaires' => 0, 'nb_reactions_donnees' => 0];

// Récupérer les publications de l'utilisateur avec leurs statistiques
$stmt = $pdo->prepare("
    SELECT p.*, 
           COUNT(DISTINCT r.id) as nb_reactions,
           COUNT(DISTINCT c.id) as nb_commentaires
    FROM publications p
    LEFT JOIN reactions r ON p.id = r.publication_id
    LEFT JOIN commentaires c ON p.id = c.publication_id
    WHERE p.user_id = ?
    GROUP BY p.id
    ORDER BY p.date_publication DESC
");
$stmt->execute([$_SESSION['user_id']]);
$mes_publications = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - <?= htmlspecialchars($user['nom'] . ' ' . $user['prenom']) ?></title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
        }

        .header {
            background: rgba(255, 255, 255, 0.95);
            padding: 20px;
            border-radius: 15px;
            margin-bottom: 20px;
            box-shadow: 0 8px 32px rgba(31, 38, 135, 0.37);
            backdrop-filter: blur(4px);
            border: 1px solid rgba(255, 255, 255, 0.18);
        }

        .nav {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }

        .logo {
            font-size: 1.8em;
            font-weight: bold;
            color: #667eea;
            text-decoration: none;
        }

        .nav-links {
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
        }

        .nav-links a {
            padding: 10px 20px;
            background: #667eea;
            color: white;
            text-decoration: none;
            border-radius: 25px;
            transition: all 0.3s;
        }

        .nav-links a:hover {
            background: #5a67d8;
            transform: translateY(-2px);
        }

        .dashboard-grid {
            display: grid;
            grid-template-columns: 1fr 2fr;
            gap: 20px;
            margin-bottom: 30px;
        }

        .profile-card {
            background: rgba(255, 255, 255, 0.95);
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 8px 32px rgba(31, 38, 135, 0.37);
            backdrop-filter: blur(4px);
            border: 1px solid rgba(255, 255, 255, 0.18);
            text-align: center;
        }

        .profile-photo {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            object-fit: cover;
            margin-bottom: 20px;
            border: 5px solid #667eea;
        }

        .profile-name {
            font-size: 1.5em;
            color: #333;
            margin-bottom: 10px;
            font-weight: bold;
        }

        .profile-email {
            color: #666;
            margin-bottom: 20px;
        }

        .upload-section {
            margin-top: 20px;
        }

        .file-input-wrapper {
            position: relative;
            display: inline-block;
            cursor: pointer;
            background: #667eea;
            color: white;
            padding: 10px 20px;
            border-radius: 25px;
            transition: all 0.3s;
        }

        .file-input-wrapper:hover {
            background: #5a67d8;
            transform: translateY(-2px);
        }

        .file-input-wrapper input {
            position: absolute;
            left: -9999px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
        }

        .stat-card {
            background: rgba(255, 255, 255, 0.95);
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 8px 32px rgba(31, 38, 135, 0.37);
            backdrop-filter: blur(4px);
            border: 1px solid rgba(255, 255, 255, 0.18);
            text-align: center;
        }

        .stat-number {
            font-size: 2.5em;
            font-weight: bold;
            color: #667eea;
            display: block;
        }

        .stat-label {
            color: #666;
            margin-top: 10px;
            font-size: 0.9em;
        }

        .publications-section {
            background: rgba(255, 255, 255, 0.95);
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 8px 32px rgba(31, 38, 135, 0.37);
            backdrop-filter: blur(4px);
            border: 1px solid rgba(255, 255, 255, 0.18);
            margin-top: 20px;
        }

        .section-title {
            font-size: 1.5em;
            color: #333;
            margin-bottom: 20px;
            border-bottom: 2px solid #667eea;
            padding-bottom: 10px;
        }

        .publication-item {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 15px;
            border-left: 4px solid #667eea;
        }

        .publication-date {
            color: #666;
            font-size: 0.9em;
            margin-bottom: 10px;
        }

        .publication-content {
            color: #333;
            line-height: 1.6;
            margin-bottom: 15px;
        }

        .publication-stats {
            display: flex;
            gap: 20px;
            font-size: 0.9em;
            color: #666;
        }

        .message {
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            text-align: center;
        }

        .message.success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .message.error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .drag-drop-area {
            border: 2px dashed #667eea;
            border-radius: 10px;
            padding: 30px;
            text-align: center;
            margin-top: 15px;
            transition: all 0.3s;
            cursor: pointer;
        }

        .drag-drop-area:hover {
            background: rgba(102, 126, 234, 0.1);
        }

        .drag-drop-area.dragover {
            background: rgba(102, 126, 234, 0.2);
            border-color: #5a67d8;
        }

        @media (max-width: 768px) {
            body {
                padding: 10px;
            }
            
            .dashboard-grid {
                grid-template-columns: 1fr;
            }
            
            .nav {
                flex-direction: column;
                text-align: center;
            }
            
            .stats-grid {
                grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <header class="header">
            <nav class="nav">
                <a href="index.php" class="logo">🎭 Blog Blagues</a>
                <div class="nav-links">
                    <a href="index.php"><i class="fas fa-home"></i> Accueil</a>
                    <?php if (isAdmin()): ?>
                        <a href="./admin.php"><i class="fas fa-cog"></i> Admin</a>
                    <?php endif; ?>
                    <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Déconnexion</a>
                </div>
            </nav>
        </header>

        <?php if ($message): ?>
            <div class="message success"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <div class="dashboard-grid">
            <div class="profile-card">
                <img src="uploads/<?= htmlspecialchars($user['photo_profil']) ?>" 
                     alt="Photo de profil" class="profile-photo"
                     onerror="this.src='uploads/default.jpg'">
                
                <h2 class="profile-name"><?= htmlspecialchars($user['nom'] . ' ' . $user['prenom']) ?></h2>
                <div class="profile-email"><?= htmlspecialchars($user['email']) ?></div>

                <div class="upload-section">
                    <form method="POST" enctype="multipart/form-data" id="photoForm">
                        <div class="drag-drop-area" id="dragDropArea">
                            <i class="fas fa-cloud-upload-alt" style="font-size: 2em; color: #667eea; margin-bottom: 10px;"></i>
                            <p>Glissez votre photo ici ou cliquez pour sélectionner</p>
                            <input type="file" name="photo_profil" accept="image/*" id="photoInput" style="display: none;">
                        </div>
                        
                        <div class="file-input-wrapper" style="margin-top: 15px;">
                            <i class="fas fa-camera"></i> Changer la photo
                            <input type="file" name="photo_profil" accept="image/*" onchange="this.form.submit()">
                        </div>
                    </form>
                </div>
            </div>

            <div class="stats-grid">
                <div class="stat-card">
                    <span class="stat-number"><?= $stats['nb_publications'] ?></span>
                    <div class="stat-label">Publications</div>
                </div>
                
                <div class="stat-card">
                    <span class="stat-number"><?= $stats['nb_commentaires'] ?></span>
                    <div class="stat-label">Commentaires</div>
                </div>
                
                <div class="stat-card">
                    <span class="stat-number"><?= $stats['nb_reactions_donnees'] ?></span>
                    <div class="stat-label">Réactions données</div>
                </div>
            </div>
        </div>

        <div class="publications-section">
            <h2 class="section-title"><i class="fas fa-newspaper"></i> Mes Publications</h2>
            
            <?php if (empty($mes_publications)): ?>
                <div style="text-align: center; padding: 40px; color: #666;">
                    <i class="fas fa-file-alt" style="font-size: 3em; margin-bottom: 15px;"></i>
                    <p>Vous n'avez encore publié aucune blague.</p>
                    <?php if (isAdmin()): ?>
                        <a href="admin.php" style="color: #667eea; text-decoration: none; font-weight: bold;">
                            Publier votre première blague
                        </a>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <?php foreach ($mes_publications as $pub): ?>
                    <div class="publication-item">
                        <div class="publication-date">
                            <i class="fas fa-calendar"></i> <?= formatDate($pub['date_publication']) ?>
                        </div>
                        
                        <div class="publication-content">
                            <?= nl2br(htmlspecialchars(truncateText($pub['contenu'], 300))) ?>
                        </div>
                        
                        <?php if ($pub['image']): ?>
                            <div style="margin: 15px 0;">
                                <img src="uploads/<?= htmlspecialchars($pub['image']) ?>" 
                                     alt="Image de la publication" 
                                     style="max-width: 200px; border-radius: 5px;">
                            </div>
                        <?php endif; ?>
                        
                        <div class="publication-stats">
                            <span><i class="fas fa-heart" style="color: #e74c3c;"></i> <?= $pub['nb_reactions'] ?> réactions</span>
                            <span><i class="fas fa-comment" style="color: #667eea;"></i> <?= $pub['nb_commentaires'] ?> commentaires</span>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // Gestion du drag and drop pour la photo de profil
        const dragDropArea = document.getElementById('dragDropArea');
        const photoInput = document.getElementById('photoInput');
        const photoForm = document.getElementById('photoForm');

        dragDropArea.addEventListener('click', () => {
            photoInput.click();
        });

        dragDropArea.addEventListener('dragover', (e) => {
            e.preventDefault();
            dragDropArea.classList.add('dragover');
        });

        dragDropArea.addEventListener('dragleave', () => {
            dragDropArea.classList.remove('dragover');
        });

        dragDropArea.addEventListener('drop', (e) => {
            e.preventDefault();
            dragDropArea.classList.remove('dragover');
            
            const files = e.dataTransfer.files;
            if (files.length > 0) {
                photoInput.files = files;
                photoForm.submit();
            }
        });

        photoInput.addEventListener('change', () => {
            if (photoInput.files.length > 0) {
                photoForm.submit();
            }
        });
    </script>
</body>
</html>