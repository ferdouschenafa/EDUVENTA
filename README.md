# EDUVENTA – Plateforme de E-Learning

![EDUVENTA](assets/images/logo.png)

## Présentation du projet

**EDUVENTA** est une plateforme d'apprentissage en ligne (E-Learning) développée dans le cadre du projet PFEL.

Elle a pour objectif de faciliter la gestion des cours, les échanges entre enseignants et étudiants, ainsi que le suivi des apprentissages à travers un environnement numérique organisé et interactif.

## Objectifs

- Faciliter l'accès aux ressources pédagogiques.
- Simplifier la gestion et la publication des cours.
- Favoriser les interactions entre enseignants et étudiants.
- Permettre le suivi de la progression des étudiants.
- Proposer un environnement adapté aux différents utilisateurs.

## Fonctionnalités principales

### 1. Espace administrateur
- Gestion des utilisateurs.
- Gestion des enseignants et des demandes d'inscription.
- Gestion des cours et des catégories.
- Gestion des inscriptions.
- Gestion des annonces, messages et notifications.

### 2. Espace enseignant
- Création et gestion des cours.
- Organisation des cours en sections et leçons.
- Ajout de ressources pédagogiques.
- Gestion des devoirs et des évaluations.
- Suivi des étudiants inscrits.

### 3. Espace étudiant
- Consultation des cours disponibles.
- Inscription aux cours.
- Consultation des leçons et ressources.
- Réalisation des devoirs et quiz.
- Suivi de la progression.
- Consultation des résultats et certificats.
- Communication avec les enseignants.

### 4. Assistant intelligent
EDUVENTA intègre un assistant basé sur l'intelligence artificielle afin d'accompagner les utilisateurs dans leur apprentissage.

## Technologies utilisées

- **Backend :** PHP
- **Frontend :** HTML, CSS, JavaScript
- **Base de données :** MySQL / MariaDB
- **Serveur local :** Apache (XAMPP)
- **API d'intelligence artificielle :** Google Gemini

## Structure du projet

```text
eduventa/
│
├── admin/          # Espace administrateur
├── auth/           # Authentification
├── config/         # Configuration de l'application
├── errors/         # Pages d'erreur
├── includes/       # Fichiers communs
├── public/         # Pages publiques
├── student/        # Espace étudiant
├── teacher/        # Espace enseignant
├── assets/         # CSS, JavaScript et images
├── uploads/        # Fichiers envoyés par les utilisateurs
├── vendor/         # Dépendances
│
├── index.php
├── .htaccess
└── README.md
```

## Installation locale

### Prérequis

- PHP 8.2 ou version compatible.
- MySQL ou MariaDB.
- Apache.
- XAMPP.
- Un navigateur web.

### Étapes d'installation

1. Installer et démarrer XAMPP.
2. Cloner ou télécharger le dépôt EDUVENTA.
3. Placer le dossier du projet dans `htdocs`.
4. Créer une base de données nommée `eduventa` dans phpMyAdmin.
5. Configurer la connexion à la base de données dans `config/database.php`.
6. Configurer la clé API Gemini dans `config/ai.php` si l'assistant IA est utilisé.
7. Ouvrir le projet dans le navigateur :

```text
http://localhost/eduventa/
```

**Remarque :** Le script SQL de création de la base de données sera fourni séparément dans le dépôt.

## Configuration et sécurité

Les fichiers contenant les informations sensibles ne sont pas publiés dans le dépôt :

- `config/database.php`
- `config/ai.php`

Des fichiers exemples sont fournis pour faciliter la configuration :

- `config/database.example.php`
- `config/ai.example.php`

Chaque utilisateur doit configurer ses propres identifiants et sa propre clé API.

## Contexte académique

Projet réalisé dans le cadre du module **PFEL – M2 IAA, octobre 2026**.

Le projet s'inscrit dans le cadre de la conception et du développement d'une plateforme de E-Learning.


## Licence

Projet universitaire à vocation pédagogique.
