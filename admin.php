<?php
require_once 'config/database.php';

if (!isLoggedIn() || !isAdmin()) {
    redirect('login.php');
}

$user = getCurrentUser($pdo);
$message = '';
$error = '';

// Gestion de l'upload de photo de profil admin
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
                
                // Créer une publication automatique pour le changement de photo
                $legende = $_POST['legende'] ?? 'Nouvelle photo de profil !';
                $stmt = $pdo->prepare("INSERT INTO publications (user_id, contenu, image) VALUES (?, ?, ?)");
                $stmt->execute([$_SESSION['user_id'], $legende, $newFileName]);
                
                $message = 'Photo de profil mise à jour et publiée avec succès !';
                $user['photo_profil'] = $newFileName;
            } else {
                $error = 'Erreur lors du téléchargement de l\'image';
            }
        } else {
            $error = 'Format d\'image non supporté. Utilisez JPG, PNG ou GIF.';
        }
    }
}

// Gestion de la publication de blagues
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publier_blague'])) {
    $contenu = trim($_POST['contenu']);
    $image = null;
    
    if (!empty($contenu)) {
        // Gestion de l'image de la publication
        if (isset($_FILES['image_publication']) && $_FILES['image_publication']['error'] === 0) {
            $uploadDir = 'uploads/';
            $file = $_FILES['image_publication'];
            $allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];
            
            if (in_array($file['type'], $allowedTypes)) {
                $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
                $image = 'post_' . time() . '_' . rand(1000, 9999) . '.' . $extension;
                
                if (!move_uploaded_file($file['tmp_name'], $uploadDir . $image)) {
                    $image = null;
                    $error = 'Erreur lors du téléchargement de l\'image';
                }
            }
        }
        
        if (empty($error)) {
            $stmt = $pdo->prepare("INSERT INTO publications (user_id, contenu, image) VALUES (?, ?, ?)");
            if ($stmt->execute([$_SESSION['user_id'], $contenu, $image])) {
                $message = 'Blague publiée avec succès !';
                $_POST = []; // Reset form
            } else {
                $error = 'Erreur lors de la publication';
            }
        }
    } else {
        $error = 'Le contenu ne peut pas être vide';
    }
}

// Récupérer les statistiques globales
$stmt = $pdo->prepare("
    SELECT 
        (SELECT COUNT(*) FROM publications WHERE user_id = ?) as nb_publications,
        (SELECT COUNT(*) FROM reactions r JOIN publications p ON r.publication_id = p.id WHERE p.user_id = ?) as nb_reactions_recues,
        (SELECT COUNT(*) FROM commentaires c JOIN publications p ON c.publication_id = p.id WHERE p.user_id = ?) as nb_commentaires_recus,
        (SELECT COUNT(*) FROM users WHERE is_admin = 0) as nb_fans
");
$stmt->execute([$_SESSION['user_id'], $_SESSION['user_id'], $_SESSION['user_id']]);
$stats = $stmt->fetch();

// Récupérer les publications récentes avec statistiques détaillées
$stmt = $pdo->prepare("
    SELECT p.*, 
           COUNT(DISTINCT r.id) as nb_reactions,
           COUNT(DISTINCT c.id) as nb_commentaires,
           GROUP_CONCAT(DISTINCT CONCAT(r.type_reaction, ':', COUNT(r.id)) SEPARATOR '|') as reactions_detail
    FROM publications p
    LEFT JOIN reactions r ON p.id = r.publication_id
    LEFT JOIN commentaires c ON p.id = c.publication_id
    WHERE p.user_id = ?
    GROUP BY p.id
    ORDER BY p.date_publication DESC
    LIMIT 5
");
$stmt->execute([$_SESSION['user_id']]);
$publications_recentes = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Administration - Blog Blagues</title>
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
            max-width: 1400px;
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

        .admin-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 30px;
        }

        .card {
            background: rgba(255, 255, 255, 0.95);
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 8px 32px rgba(31, 38, 135, 0.37);
            backdrop-filter: blur(4px);
            border: 1px solid rgba(255, 255, 255, 0.18);
        }

        .card-title {
            font-size: 1.5em;
            color: #333;
            margin-bottom: 20px;
            border-bottom: 2px solid #667eea;
            padding-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .profile-section {
            text-align: center;
        }

        .admin-photo {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            object-fit: cover;
            margin-bottom: 15px;
            border: 4px solid #667eea;
        }

        .admin-name {
            font-size: 1.3em;
            color: #333;
            margin-bottom: 5px;
            font-weight: bold;
        }

        .admin-email {
            color: #666;
            margin-bottom: 20px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: rgba(255, 255, 255, 0.95);
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 8px 32px rgba(31, 38, 135, 0.37);
            backdrop-filter: blur(4px);
            border: 1px solid rgba(255, 255, 255, 0.18);
            text-align: center;
            transition: transform 0.3s;
        }

        .stat-card:hover {
            transform: translateY(-5px);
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

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 5px;
            color: #333;
            font-weight: 500;
        }

        .form-group input,
        .form-group textarea {
            width: 100%;
            padding: 12px;
            border: 2px solid #e1e8ed;
            border-radius: 10px;
            font-size: 16px;
            transition: border-color 0.3s;
        }

        .form-group input:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #667eea;
        }

        .form-group textarea {
            resize: vertical;
            min-height: 120px;
        }

        .btn {
            background: #667eea;
            color: white;
            padding: 12px 25px;
            border: none;
            border-radius: 25px;
            cursor: pointer;
            font-size: 16px;
            transition: all 0.3s;
            text-decoration: none;
            display: inline-block;
        }

        .btn:hover {
            background: #5a67d8;
            transform: translateY(-2px);
        }

        .btn-success {
            background: #28a745;
        }

        .btn-success:hover {
            background: #218838;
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

        .publication-preview {
            background: #f8f9fa;
            padding: 15px;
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
            margin-bottom: 10px;
        }

        .publication-stats {
            display: flex;
            gap: 15px;
            font-size: 0.9em;
            color: #666;
        }

        .file-upload-area {
            border: 2px dashed #667eea;
            border-radius: 10px;
            padding: 20px;
            text-align: center;
            margin-top: 10px;
            transition: all 0.3s;
            cursor: pointer;
        }

        .file-upload-area:hover {
            background: rgba(102, 126, 234, 0.1);
        }

        .file-upload-area.dragover {
            background: rgba(102, 126, 234, 0.2);
            border-color: #5a67d8;
        }

        @media (max-width: 1200px) {
            .admin-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 768px) {
            body {
                padding: 10px;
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
                <a href="index.php" class="logo">🎭 Blog Blagues - Administration</a>
                <div class="nav-links">
                    <a href="index.php"><i class="fas fa-home"></i> Accueil</a>
                    <a href="dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                    <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Déconnexion</a>
                </div>
            </nav>
        </header>

        <?php if ($message): ?>
            <div class="message success"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="message error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <!-- Statistiques globales -->
        <div class="stats-grid">
            <div class="stat-card">
                <span class="stat-number"><?= $stats['nb_publications'] ?? 0 ?></span>
                <div class="stat-label">Publications totales</div>
            </div>
            
            <div class="stat-card">
                <span class="stat-number"><?= $stats['nb_reactions_recues'] ?? 0 ?></span>
                <div class="stat-label">Réactions reçues</div>
            </div>
            
            <div class="stat-card">
                <span class="stat-number"><?= $stats['nb_commentaires_recus'] ?? 0 ?></span>
                <div class="stat-label">Commentaires reçus</div>
            </div>
            
            <div class="stat-card">
                <span class="stat-number"><?= $stats['nb_fans'] ?? 0 ?></span>
                <div class="stat-label">Fans inscrits</div>
            </div>
        </div>

        <div class="admin-grid">
            <!-- Profil Admin -->
            <div class="card">
                <h2 class="card-title"><i class="fas fa-user-shield"></i> Profil Administrateur</h2>
                
                <div class="profile-section">
                    <img src="uploads/<?= htmlspecialchars($user['photo_profil']) ?>" 
                         alt="Photo admin" class="admin-photo"
                         onerror="this.src='uploads/default.jpg'">
                    
                    <div class="admin-name"><?= htmlspecialchars($user['nom'] . ' ' . $user['prenom']) ?></div>
                    <div class="admin-email"><?= htmlspecialchars($user['email']) ?></div>

                    <form method="POST" enctype="multipart/form-data">
                        <div class="form-group">
                            <label>Légende pour la nouvelle photo</label>
                            <input type="text" name="legende" placeholder="Nouvelle photo de profil !" 
                                   value="Nouvelle photo de profil !">
                        </div>
                        
                        <div class="file-upload-area" onclick="document.getElementById('photoInput').click()">
                            <i class="fas fa-camera" style="font-size: 2em; color: #667eea; margin-bottom: 10px;"></i>
                            <p>Changer la photo de profil</p>
                            <input type="file" id="photoInput" name="photo_profil" accept="image/*" 
                                   style="display: none;" onchange="this.form.submit()">
                        </div>
                    </form>
                </div>
            </div>

            <!-- Publication de blagues -->
            <div class="card">
                <h2 class="card-title"><i class="fas fa-plus-circle"></i> Publier une nouvelle blague</h2>
                
                <form method="POST" enctype="multipart/form-data">
                    <div class="form-group">
                        <label for="contenu">Contenu de la blague</label>
                        <textarea id="contenu" name="contenu" placeholder="Écrivez votre blague ici..." 
                                  required><?= htmlspecialchars($_POST['contenu'] ?? '') ?></textarea>
                    </div>

                    <div class="form-group">
                        <label>Image (optionnelle)</label>
                        <div class="file-upload-area" onclick="document.getElementById('imageInput').click()">
                            <i class="fas fa-image" style="font-size: 2em; color: #667eea; margin-bottom: 10px;"></i>
                            <p>Ajouter une image à votre blague</p>
                            <input type="file" id="imageInput" name="image_publication" accept="image/*" style="display: none;">
                        </div>
                        <div id="imagePreview" style="margin-top: 10px;"></div>
                    </div>

                    <button type="submit" name="publier_blague" class="btn btn-success">
                        <i class="fas fa-paper-plane"></i> Publier la blague
                    </button>
                </form>
            </div>
        </div>

        <!-- Publications récentes -->
        <div class="card">
            <h2 class="card-title"><i class="fas fa-newspaper"></i> Publications récentes</h2>
            
            <?php if (empty($publications_recentes)): ?>
                <div style="text-align: center; padding: 40px; color: #666;">
                    <i class="fas fa-file-alt" style="font-size: 3em; margin-bottom: 15px;"></i>
                    <p>Aucune publication pour le moment.</p>
                    <p>Utilisez le formulaire ci-dessus pour publier votre première blague !</p>
                </div>
            <?php else: ?>
                <?php foreach ($publications_recentes as $pub): ?>
                    <div class="publication-preview">
                        <div class="publication-date">
                            <i class="fas fa-calendar"></i> <?= formatDate($pub['date_publication']) ?>
                        </div>
                        
                        <div class="publication-content">
                            <?= nl2br(htmlspecialchars(truncateText($pub['contenu'], 200))) ?>
                        </div>
                        
                        <?php if ($pub['image']): ?>
                            <div style="margin: 10px 0;">
                                <img src="uploads/<?= htmlspecialchars($pub['image']) ?>" 
                                     alt="Image" style="max-width: 150px; border-radius: 5px;">
                            </div>
                        <?php endif; ?>
                        
                        <div class="publication-stats">
                            <span><i class="fas fa-heart" style="color: #e74c3c;"></i> <?= $pub['nb_reactions'] ?> réactions</span>
                            <span><i class="fas fa-comment" style="color: #667eea;"></i> <?= $pub['nb_commentaires'] ?> commentaires</span>
                        </div>
                    </div>
                <?php endforeach; ?>
                
                <div style="text-align: center; margin-top: 20px;">
                    <a href="dashboard.php" class="btn">Voir toutes mes publications</a>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // Prévisualisation de l'image
        document.getElementById('imageInput').addEventListener('change', function(e) {
            const file = e.target.files[0];
            const preview = document.getElementById('imagePreview');
            
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    preview.innerHTML = `
                        <img src="${e.target.result}" style="max-width: 200px; border-radius: 5px; margin-top: 10px;">
                        <p style="margin-top: 5px; color: #666;">Image sélectionnée: ${file.name}</p>
                    `;
                };
                reader.readAsDataURL(file);
            } else {
                preview.innerHTML = '';
            }
        });

        // Drag and drop pour les images
        document.querySelectorAll('.file-upload-area').forEach(area => {
            area.addEventListener('dragover', (e) => {
                e.preventDefault();
                area.classList.add('dragover');
            });

            area.addEventListener('dragleave', () => {
                area.classList.remove('dragover');
            });

            area.addEventListener('drop', (e) => {
                e.preventDefault();
                area.classList.remove('dragover');
                
                const files = e.dataTransfer.files;
                if (files.length > 0) {
                    const input = area.querySelector('input[type="file"]');
                    input.files = files;
                    
                    // Déclencher l'événement change pour la prévisualisation
                    if (input.id === 'imageInput') {
                        input.dispatchEvent(new Event('change'));
                    }
                }
            });
        });
    </script>
</body>
</html>