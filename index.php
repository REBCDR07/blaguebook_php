<?php
require_once 'config/database.php';

$message = '';
$error = '';

// Gestion de la publication de nouvelles blagues (admin uniquement)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publier_blague']) && isLoggedIn() && isAdmin()) {
    $contenu = trim($_POST['contenu']);
    $image = null;
    
    if (!empty($contenu)) {
        // Gestion de l'image de la publication
        if (isset($_FILES['image_publication']) && $_FILES['image_publication']['error'] === 0) {
            $uploadDir = 'uploads/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }
            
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

// Récupération des publications avec leurs auteurs
$stmt = $pdo->prepare("
    SELECT p.*, u.nom, u.prenom, u.photo_profil as author_photo,
           COUNT(DISTINCT r.id) as nb_reactions,
           COUNT(DISTINCT c.id) as nb_commentaires
    FROM publications p
    JOIN users u ON p.user_id = u.id
    LEFT JOIN reactions r ON p.id = r.publication_id
    LEFT JOIN commentaires c ON p.id = c.publication_id
    GROUP BY p.id
    ORDER BY p.date_publication DESC
");
$stmt->execute();
$publications = $stmt->fetchAll();

// Gestion des actions AJAX
if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    if (!isLoggedIn()) {
        echo json_encode(['success' => false, 'message' => 'Vous devez être connecté']);
        exit;
    }
    
    if ($_POST['action'] === 'toggle_reaction') {
        $publication_id = $_POST['publication_id'];
        $reaction_type = $_POST['reaction_type'];
        
        // Vérifier si l'utilisateur a déjà réagi
        $stmt = $pdo->prepare("SELECT id FROM reactions WHERE user_id = ? AND publication_id = ?");
        $stmt->execute([$_SESSION['user_id'], $publication_id]);
        $existing = $stmt->fetch();
        
        if ($existing) {
            // Supprimer la réaction existante
            $stmt = $pdo->prepare("DELETE FROM reactions WHERE user_id = ? AND publication_id = ?");
            $stmt->execute([$_SESSION['user_id'], $publication_id]);
        } else {
            // Ajouter nouvelle réaction
            $stmt = $pdo->prepare("INSERT INTO reactions (user_id, publication_id, type_reaction) VALUES (?, ?, ?)");
            $stmt->execute([$_SESSION['user_id'], $publication_id, $reaction_type]);
        }
        
        // Compter les nouvelles réactions
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM reactions WHERE publication_id = ?");
        $stmt->execute([$publication_id]);
        $count = $stmt->fetchColumn();
        
        echo json_encode(['success' => true, 'count' => $count]);
        exit;
    }
    
    if ($_POST['action'] === 'add_comment') {
        $publication_id = $_POST['publication_id'];
        $contenu = trim($_POST['contenu']);
        
        if (!empty($contenu)) {
            $stmt = $pdo->prepare("INSERT INTO commentaires (user_id, publication_id, contenu) VALUES (?, ?, ?)");
            $stmt->execute([$_SESSION['user_id'], $publication_id, $contenu]);
            
            // Récupérer le commentaire avec les infos de l'utilisateur
            $stmt = $pdo->prepare("
                SELECT c.*, u.nom, u.prenom, u.photo_profil
                FROM commentaires c
                JOIN users u ON c.user_id = u.id
                WHERE c.id = ?
            ");
            $stmt->execute([$pdo->lastInsertId()]);
            $comment = $stmt->fetch();
            
            echo json_encode(['success' => true, 'comment' => $comment]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Le commentaire ne peut pas être vide']);
        }
        exit;
    }
}

// Récupérer les commentaires pour une publication
function getComments($pdo, $publication_id) {
    $stmt = $pdo->prepare("
        SELECT c.*, u.nom, u.prenom, u.photo_profil,
               COUNT(lc.id) as nb_likes
        FROM commentaires c
        JOIN users u ON c.user_id = u.id
        LEFT JOIN likes_commentaires lc ON c.id = lc.commentaire_id
        WHERE c.publication_id = ?
        GROUP BY c.id
        ORDER BY c.date_commentaire ASC
    ");
    $stmt->execute([$publication_id]);
    return $stmt->fetchAll();
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Blog Interactif - Blagues & Humour</title>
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
            max-width: 800px;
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

        .publish-section {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 20px;
            box-shadow: 0 8px 32px rgba(31, 38, 135, 0.37);
            backdrop-filter: blur(4px);
            border: 1px solid rgba(255, 255, 255, 0.18);
        }

        .publish-header {
            display: flex;
            align-items: center;
            margin-bottom: 20px;
        }

        .admin-photo {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            object-fit: cover;
            margin-right: 15px;
            border: 2px solid #667eea;
        }

        .publish-title {
            font-size: 1.3em;
            color: #333;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group textarea {
            width: 100%;
            padding: 15px;
            border: 2px solid #e1e8ed;
            border-radius: 10px;
            font-size: 16px;
            resize: vertical;
            min-height: 120px;
            transition: border-color 0.3s;
        }

        .form-group textarea:focus {
            outline: none;
            border-color: #667eea;
        }

        .file-upload-area {
            border: 2px dashed #667eea;
            border-radius: 10px;
            padding: 20px;
            text-align: center;
            margin: 10px 0;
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

        .btn-publish {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 12px 25px;
            border: none;
            border-radius: 25px;
            cursor: pointer;
            font-size: 16px;
            transition: all 0.3s;
            font-weight: 600;
        }

        .btn-publish:hover {
            transform: translateY(-2px);
        }

        .publication-card {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 20px;
            box-shadow: 0 8px 32px rgba(31, 38, 135, 0.37);
            backdrop-filter: blur(4px);
            border: 1px solid rgba(255, 255, 255, 0.18);
            transition: transform 0.3s;
        }

        .publication-card:hover {
            transform: translateY(-5px);
        }

        .author-info {
            display: flex;
            align-items: center;
            margin-bottom: 15px;
        }

        .author-photo {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            object-fit: cover;
            margin-right: 15px;
        }

        .author-details h3 {
            color: #333;
            font-size: 1.1em;
        }

        .author-details span {
            color: #666;
            font-size: 0.9em;
        }

        .publication-content {
            margin: 20px 0;
            line-height: 1.6;
            color: #333;
        }

        .publication-image {
            width: 100%;
            max-height: 400px;
            object-fit: cover;
            border-radius: 10px;
            margin: 15px 0;
        }

        .reactions {
            display: flex;
            gap: 15px;
            margin: 20px 0;
            padding: 15px 0;
            border-top: 1px solid #eee;
        }

        .reaction-btn {
            background: none;
            border: none;
            padding: 8px 12px;
            border-radius: 20px;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .reaction-btn:hover {
            background: #f0f0f0;
            transform: scale(1.05);
        }

        .reaction-btn.active {
            background: #667eea;
            color: white;
        }

        .comments-section {
            border-top: 1px solid #eee;
            padding-top: 20px;
            margin-top: 20px;
        }

        .comment {
            display: flex;
            margin-bottom: 15px;
            padding: 10px;
            background: #f8f9fa;
            border-radius: 10px;
        }

        .comment-photo {
            width: 35px;
            height: 35px;
            border-radius: 50%;
            object-fit: cover;
            margin-right: 10px;
        }

        .comment-content {
            flex: 1;
        }

        .comment-author {
            font-weight: bold;
            color: #333;
            margin-bottom: 5px;
        }

        .comment-text {
            color: #555;
            line-height: 1.4;
        }

        .comment-form {
            margin-top: 15px;
        }

        .comment-input {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 20px;
            resize: none;
            outline: none;
        }

        .btn-primary {
            background: #667eea;
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 20px;
            cursor: pointer;
            margin-top: 10px;
            transition: all 0.3s;
        }

        .btn-primary:hover {
            background: #5a67d8;
            transform: translateY(-2px);
        }

        .voir-plus {
            color: #667eea;
            cursor: pointer;
            text-decoration: underline;
            font-weight: bold;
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

        @media (max-width: 768px) {
            body {
                padding: 10px;
            }
            
            .nav {
                flex-direction: column;
                text-align: center;
            }
            
            .publication-card {
                padding: 15px;
            }
            
            .reactions {
                flex-wrap: wrap;
                gap: 10px;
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
                    <?php if (isLoggedIn()): ?>
                        <a href="dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                        <?php if (isAdmin()): ?>
                            <a href="admin.php"><i class="fas fa-cog"></i> Admin</a>
                        <?php endif; ?>
                        <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Déconnexion</a>
                    <?php else: ?>
                        <a href="login.php"><i class="fas fa-sign-in-alt"></i> Connexion</a>
                        <a href="register.php"><i class="fas fa-user-plus"></i> Inscription</a>
                    <?php endif; ?>
                </div>
            </nav>
        </header>

        <?php if ($message): ?>
            <div class="message success"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="message error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <!-- Section de publication pour les admins -->
        <?php if (isLoggedIn() && isAdmin()): ?>
            <div class="publish-section">
                <div class="publish-header">
                    <?php $currentUser = getCurrentUser($pdo); ?>
                    <img src="uploads/<?= htmlspecialchars($currentUser['photo_profil']) ?>" 
                         alt="Photo admin" class="admin-photo"
                         onerror="this.src='uploads/default.jpg'">
                    <div class="publish-title">📝 Publier une nouvelle blague</div>
                </div>

                <form method="POST" enctype="multipart/form-data">
                    <div class="form-group">
                        <textarea name="contenu" placeholder="Partagez une nouvelle blague hilarante..." 
                                  required><?= htmlspecialchars($_POST['contenu'] ?? '') ?></textarea>
                    </div>

                    <div class="file-upload-area" onclick="document.getElementById('imageInput').click()">
                        <i class="fas fa-image" style="font-size: 2em; color: #667eea; margin-bottom: 10px;"></i>
                        <p>Ajouter une image à votre blague</p>
                        <input type="file" id="imageInput" name="image_publication" accept="image/*" style="display: none;">
                    </div>
                    <div id="imagePreview" style="margin-top: 10px;"></div>

                    <button type="submit" name="publier_blague" class="btn-publish">
                        <i class="fas fa-paper-plane"></i> Publier la blague
                    </button>
                </form>
            </div>
        <?php endif; ?>

        <main>
            <?php if (empty($publications)): ?>
                <div class="publication-card" style="text-align: center;">
                    <h2>🎭 Bienvenue sur le Blog Blagues !</h2>
                    <p>Aucune blague n'a encore été publiée. Revenez bientôt pour rire un bon coup !</p>
                    <?php if (isLoggedIn() && isAdmin()): ?>
                        <p style="margin-top: 15px; color: #667eea; font-weight: bold;">
                            Vous êtes administrateur, utilisez le formulaire ci-dessus pour publier votre première blague !
                        </p>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <?php foreach ($publications as $pub): ?>
                    <article class="publication-card" data-id="<?= $pub['id'] ?>">
                        <div class="author-info">
                            <img src="uploads/<?= htmlspecialchars($pub['author_photo']) ?>" 
                                 alt="Photo de <?= htmlspecialchars($pub['nom']) ?>" 
                                 class="author-photo"
                                 onerror="this.src='uploads/default.jpg'">
                            <div class="author-details">
                                <h3><?= htmlspecialchars($pub['nom'] . ' ' . $pub['prenom']) ?></h3>
                                <span><?= formatDate($pub['date_publication']) ?></span>
                            </div>
                        </div>

                        <div class="publication-content">
                            <?php 
                            $contenu = htmlspecialchars($pub['contenu']);
                            if (strlen($contenu) > 200): ?>
                                <div class="contenu-court"><?= truncateText($contenu, 200) ?>
                                    <span class="voir-plus" onclick="toggleContent(this)"> Voir plus</span>
                                </div>
                                <div class="contenu-complet" style="display: none;"><?= nl2br($contenu) ?>
                                    <span class="voir-plus" onclick="toggleContent(this)"> Voir moins</span>
                                </div>
                            <?php else: ?>
                                <div><?= nl2br($contenu) ?></div>
                            <?php endif; ?>

                            <?php if ($pub['image']): ?>
                                <img src="uploads/<?= htmlspecialchars($pub['image']) ?>" 
                                     alt="Image de la publication" 
                                     class="publication-image">
                            <?php endif; ?>
                        </div>

                        <div class="reactions">
                            <button class="reaction-btn" onclick="toggleReaction(<?= $pub['id'] ?>, 'like')">
                                ❤️ <span id="like-<?= $pub['id'] ?>"><?= $pub['nb_reactions'] ?></span>
                            </button>
                            <button class="reaction-btn" onclick="toggleReaction(<?= $pub['id'] ?>, 'drole')">
                                😂 Drôle
                            </button>
                            <button class="reaction-btn" onclick="toggleReaction(<?= $pub['id'] ?>, 'wow')">
                                😝 Wow
                            </button>
                            <button class="reaction-btn" onclick="toggleComments(<?= $pub['id'] ?>)">
                                💬 <?= $pub['nb_commentaires'] ?> Commentaires
                            </button>
                        </div>

                        <div class="comments-section" id="comments-<?= $pub['id'] ?>" style="display: none;">
                            <div class="comments-list">
                                <?php 
                                $comments = getComments($pdo, $pub['id']);
                                foreach ($comments as $comment): ?>
                                    <div class="comment">
                                        <img src="uploads/<?= htmlspecialchars($comment['photo_profil']) ?>" 
                                             alt="Photo" class="comment-photo"
                                             onerror="this.src='uploads/default.jpg'">
                                        <div class="comment-content">
                                            <div class="comment-author"><?= htmlspecialchars($comment['nom'] . ' ' . $comment['prenom']) ?></div>
                                            <div class="comment-text"><?= htmlspecialchars($comment['contenu']) ?></div>
                                            <small><?= formatDate($comment['date_commentaire']) ?></small>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <?php if (isLoggedIn()): ?>
                                <div class="comment-form">
                                    <textarea class="comment-input" placeholder="Écrivez un commentaire..." rows="2"></textarea>
                                    <button class="btn-primary" onclick="addComment(<?= $pub['id'] ?>, this)">
                                        Commenter
                                    </button>
                                </div>
                            <?php else: ?>
                                <p><a href="login.php">Connectez-vous</a> pour commenter</p>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </main>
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
        const fileUploadArea = document.querySelector('.file-upload-area');
        if (fileUploadArea) {
            fileUploadArea.addEventListener('dragover', (e) => {
                e.preventDefault();
                fileUploadArea.classList.add('dragover');
            });

            fileUploadArea.addEventListener('dragleave', () => {
                fileUploadArea.classList.remove('dragover');
            });

            fileUploadArea.addEventListener('drop', (e) => {
                e.preventDefault();
                fileUploadArea.classList.remove('dragover');
                
                const files = e.dataTransfer.files;
                if (files.length > 0) {
                    document.getElementById('imageInput').files = files;
                    document.getElementById('imageInput').dispatchEvent(new Event('change'));
                }
            });
        }

        function toggleContent(element) {
            const card = element.closest('.publication-card');
            const contenuCourt = card.querySelector('.contenu-court');
            const contenuComplet = card.querySelector('.contenu-complet');
            
            if (contenuCourt.style.display !== 'none') {
                contenuCourt.style.display = 'none';
                contenuComplet.style.display = 'block';
            } else {
                contenuCourt.style.display = 'block';
                contenuComplet.style.display = 'none';
            }
        }

        function toggleReaction(publicationId, reactionType) {
            fetch('index.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=toggle_reaction&publication_id=${publicationId}&reaction_type=${reactionType}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    document.getElementById(`like-${publicationId}`).textContent = data.count;
                } else {
                    alert(data.message || 'Erreur lors de la réaction');
                }
            })
            .catch(error => console.error('Erreur:', error));
        }

        function toggleComments(publicationId) {
            const commentsSection = document.getElementById(`comments-${publicationId}`);
            commentsSection.style.display = commentsSection.style.display === 'none' ? 'block' : 'none';
        }

        function addComment(publicationId, button) {
            const form = button.closest('.comment-form');
            const textarea = form.querySelector('.comment-input');
            const contenu = textarea.value.trim();

            if (!contenu) {
                alert('Veuillez écrire un commentaire');
                return;
            }

            fetch('index.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=add_comment&publication_id=${publicationId}&contenu=${encodeURIComponent(contenu)}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const comment = data.comment;
                    const commentsList = form.previousElementSibling;
                    
                    const newComment = document.createElement('div');
                    newComment.className = 'comment';
                    newComment.innerHTML = `
                        <img src="uploads/${comment.photo_profil}" alt="Photo" class="comment-photo" 
                             onerror="this.src='uploads/default.jpg'">
                        <div class="comment-content">
                            <div class="comment-author">${comment.nom} ${comment.prenom}</div>
                            <div class="comment-text">${comment.contenu}</div>
                            <small>À l'instant</small>
                        </div>
                    `;
                    
                    commentsList.appendChild(newComment);
                    textarea.value = '';
                } else {
                    alert(data.message || 'Erreur lors de l\'ajout du commentaire');
                }
            })
            .catch(error => console.error('Erreur:', error));
        }
    </script>
</body>
</html>