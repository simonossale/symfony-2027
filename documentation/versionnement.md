# Versionnement

Les tags `chapitre-NN` identifient l’état validé de chaque étape. Les tags existants ne doivent pas être déplacés après publication ; une correction reçoit un nouveau tag, par exemple `chapitre-06-v1.1`. Le tag `edition-2027` sera créé uniquement lors de l’assemblage final.

Dans le livre, mentionner le projet, le chemin relatif et le tag ; préciser si l’extrait est incomplet. Après les exercices, ajouter le chemin `corriges/chapitre-NN/`. Avant publication, remplacer les mentions provisoires par des liens vérifiés vers le tag et générer le QR code du dépôt. Les solutions Word/PDF restent aussi disponibles dans le dossier interne de production.

Pour travailler à partir d’un tag : `git switch -c pratique-chapitre-06 chapitre-06` (lorsque ce tag existera).
