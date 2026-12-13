#!/bin/sh
set -e

if [ "$1" = 'frankenphp' ] || [ "$1" = 'php' ] || [ "$1" = 'bin/console' ]; then

	# Secrets de developpement : generes au hasard UNE seule fois dans .env.local (ignore par Git),
	# pour qu'aucun secret ne soit ecrit dans le depot. En production, ils viennent de l'environnement.
	if [ "$APP_ENV" != 'prod' ]; then
		touch .env.local
		# Si le fichier ne finit pas par un retour a la ligne, on en ajoute un avant d'ecrire
		if [ -s .env.local ] && [ -n "$(tail -c 1 .env.local)" ]; then
			echo >> .env.local
		fi
		# Les anciennes valeurs de developpement ont ete publiees dans d'anciens commits : elles sont
		# REVOQUEES. Si .env.local en utilise encore une, on la supprime pour en regenerer une neuve.
		# (On ne garde ici que leurs empreintes SHA-256, jamais les valeurs elles-memes.)
		REVOKED='aa24f7aa56cbd40d2007db0cee3e911ffe3f48dfb25295f0f39eddf037d55858 3f2092ccc1f545ddd04eb594ae380085fb4dc4015710972f890014cfce10029b'
		for var in APP_SECRET MERCURE_JWT_SECRET CADDY_MERCURE_JWT_SECRET; do
			val=$(grep "^$var=" .env.local | tail -n 1 | cut -d '=' -f 2- | tr -d '"')
			[ -n "$val" ] || continue
			hash=$(printf '%s' "$val" | sha256sum | cut -d ' ' -f 1)
			case " $REVOKED " in
				*" $hash "*)
					sed -i "/^$var=/d" .env.local
					echo "$var : ancienne valeur revoquee, une nouvelle va etre generee"
					;;
			esac
		done
		if ! grep -q '^APP_SECRET=.' .env.local; then
			echo "APP_SECRET=$(php -r 'echo bin2hex(random_bytes(16));')" >> .env.local
			echo 'APP_SECRET genere dans .env.local'
		fi
		if ! grep -q '^MERCURE_JWT_SECRET=.' .env.local; then
			echo "MERCURE_JWT_SECRET=$(php -r 'echo bin2hex(random_bytes(32));')" >> .env.local
			echo 'MERCURE_JWT_SECRET genere dans .env.local'
		fi
		if [ -z "$MERCURE_JWT_SECRET" ]; then
			MERCURE_JWT_SECRET=$(grep '^MERCURE_JWT_SECRET=' .env.local | tail -n 1 | cut -d '=' -f 2- | tr -d '"')
		fi
	fi

	# Le hub Mercure (Caddy) et Symfony signent / verifient les jetons avec le meme secret
	export MERCURE_PUBLISHER_JWT_KEY="${MERCURE_PUBLISHER_JWT_KEY:-$MERCURE_JWT_SECRET}"
	export MERCURE_SUBSCRIBER_JWT_KEY="${MERCURE_SUBSCRIBER_JWT_KEY:-$MERCURE_JWT_SECRET}"

	if [ -z "$(ls -A 'vendor/' 2>/dev/null)" ]; then
		composer install --prefer-dist --no-progress --no-interaction
	fi

	# Display information about the current project
	# Or about an error in project initialization
	php bin/console -V

	if grep -q ^DATABASE_URL= .env; then
		echo 'Waiting for database to be ready...'
		ATTEMPTS_LEFT_TO_REACH_DATABASE=60
		until [ $ATTEMPTS_LEFT_TO_REACH_DATABASE -eq 0 ] || DATABASE_ERROR=$(php bin/console dbal:run-sql -q "SELECT 1" 2>&1); do
			if [ $? -eq 255 ]; then
				# If the Doctrine command exits with 255, an unrecoverable error occurred
				ATTEMPTS_LEFT_TO_REACH_DATABASE=0
				break
			fi
			sleep 1
			ATTEMPTS_LEFT_TO_REACH_DATABASE=$((ATTEMPTS_LEFT_TO_REACH_DATABASE - 1))
			echo "Still waiting for database to be ready... Or maybe the database is not reachable. $ATTEMPTS_LEFT_TO_REACH_DATABASE attempts left."
		done

		if [ $ATTEMPTS_LEFT_TO_REACH_DATABASE -eq 0 ]; then
			echo 'The database is not up or not reachable:'
			echo "$DATABASE_ERROR"
			exit 1
		else
			echo 'The database is now ready and reachable'
		fi

		if find ./migrations -iname '*.php' -print -quit | grep --quiet .; then
			php bin/console doctrine:migrations:migrate --no-interaction --all-or-nothing
		fi
	fi

	# Feuille de style Tailwind en developpement (assets/styles/app.css -> var/tailwind/app.built.css).
	# Le 1er lancement telecharge le binaire Tailwind officiel. En production, elle est compilee
	# une fois pour toutes dans l'image (voir le Dockerfile).
	if [ "$1" = 'frankenphp' ] && [ "$APP_ENV" != 'prod' ]; then
		if ! php bin/console tailwind:build; then
			echo 'ATTENTION : Tailwind n'"'"'a pas pu compiler la feuille de style (connexion a GitHub ?). Relancez : docker compose restart php'
		fi
		# Recompile tout seul quand on modifie un template (journal : var/log/tailwind.log)
		mkdir -p var/log
		nohup php bin/console tailwind:build --watch > var/log/tailwind.log 2>&1 &
	fi

	echo 'PHP app ready!'
fi

exec docker-php-entrypoint "$@"
