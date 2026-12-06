# Skill Management

A Drupal 11 site where you search for skills, add them to your list, and record how long you've used each one. It works out a level from the experience you enter.

Demo: https://sshrishti.com/skill-management/web/skills

## How it works

Type in the search box to find a skill, click it to add it, then enter your experience in years or months and save. The level is calculated on the server:

| Experience | Level |
| --- | --- |
| under 1 year | Beginner |
| 1 to 3 years | Intermediate |
| 3 to 5 years | Advanced |
| 5+ years | Expert |

Logged-in users' skills are saved in the database. Anonymous visitors (anyone trying the demo) get their own list kept in their session, so they don't see or change each other's data.

## The custom module

Everything lives in `web/modules/custom/skill_management/`:

- `src/Entity/`: `Skill` and `UserSkill` content entities
- `src/Controller/SkillApiController.php`: the JSON endpoints below
- `src/Plugin/Block/`: the block that puts the skill picker on a page
- `js/`: the React skill picker, bundled with webpack into `js/dist/`

Stack: Drupal 11.4, PHP 8.3, MySQL/MariaDB, React.

## Setup

```bash
git clone https://github.com/ssharma14/skill-management.git
cd skill-management
composer install
```

Set your database in `web/sites/default/settings.php`, then:

```bash
cd web
../vendor/bin/drush site:install --db-url=mysql://user:pass@localhost/dbname
../vendor/bin/drush en skill_management
../vendor/bin/drush cr
```

After pulling new changes on an existing site, run `composer install`, then `vendor/bin/drush updb -y && vendor/bin/drush cr`.

To rebuild the React picker:

```bash
cd web/modules/custom/skill_management/js
npm install
npm run build
```

## API

The user-skill endpoints always act on whoever is visiting. There's no `user_id` parameter. POST requests need a CSRF token from `/session/token`.

| Method | Route | What it does |
| --- | --- | --- |
| `GET` | `/api/skills?search=javascript` | Search skills |
| `GET` | `/api/user-skills` | Your saved skills |
| `POST` | `/api/user-skills/save` | Save skills with experience |
| `POST` | `/api/user-skills/{id}/delete` | Remove a saved skill |

Example save body:

```json
{
  "skills": [
    { "id": 123, "experience": 36, "unit": "months" }
  ]
}
```
