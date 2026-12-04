# Historique des perfs de Psalm master

Mesure en continu les étapes de l’historique first-parent de `vimeo/psalm` master depuis `7.0.0-beta1` (surtout des merges de PR), chacune contre son premier parent, avec le harness `bin/perf` de vimeo/psalm master (même corpus, base et head côte à côte sur le même runner). Les résultats s’accumulent dans `data/`, la chronologie est dans `timeline.json` et ci-dessous.

## Fonctionnement

`.github/workflows/perf-history.yml` tourne en continu, une seule mesure à la fois (groupe de concurrence `perf-history`) : chaque run enregistré relance le suivant, et un cron toutes les 5 minutes reprend la main si la chaîne s’arrête. `bin/pick.php` choisit quoi mesurer, dans cet ordre :

1. **confirm** : une étape suspecte sur une seule mesure est re-mesurée (jusqu’à 4 fois) ;
2. **queued** : les entrées de `queue.json`, dans l’ordre, chacune jusqu’à `times` mesures (2 par défaut). `head` seul mesure une étape contre son premier parent, `base` + `head` un intervalle. Une entrée servie peut rester dans le fichier ;
3. **step (new merge)** : les étapes non mesurées des dernières 6 h, la plus récente d’abord (pour alerter vite sur les nouveaux merges ; au-delà, elles rejoignent le tirage) ;
4. tirage aléatoire :
   - 7 % **control** : re-mesure d’une étape déjà mesurée ;
   - 3 % **aa** : le même commit des deux côtés, pour mesurer le bruit ;
   - 15 % **span** : un intervalle de 8 à 64 étapes, ou tout depuis `7.0.0-beta1` (une fois sur cinq) ;
   - sinon **step** : une étape non mesurée, prise 6 fois sur 10 dans un span dont les étapes mesurées n’expliquent pas l’écart.

**Versions figées** : l’historique tourne en PHP 8.5 (des commits de mi-novembre plantent en 8.6 sur la dépréciation de `SORT_LOCALE_STRING`), sauf les mesures dont un côté date d’avant décembre 2025 et n’accepte pas 8.5 dans son `composer.json` : les deux côtés tournent alors en PHP 8.4, et le corpus (projets et leurs `ref`) est toujours celui de `bin/perf/corpus.yml` sur master au moment du run, quel que soit l’âge des commits mesurés. Les dépendances de Psalm comme celles des projets sont résolues au moment du run, les mêmes pour base et head (sauf si le `composer.json` de Psalm diffère entre les deux).

Les étapes qui ne touchent que `docs/`, `tests/`, `.github/`, `.agents/`, `skills/`, `bin/perf/` ou des `.md` sont ignorées.

**Raisons d’alerte** (sur une mesure) : un projet à plus de +2 % de mémoire Psalm, la moyenne des projets à plus de +1 % de mémoire ou +5 % de temps, ou head qui plante ou dépasse le temps alors que base passe. Une raison est **confirmée** quand elle apparaît sur au moins 2 mesures et sur la majorité ; le workflow ouvre alors une issue sur ce fork (une par étape, `alerted.json` garde la trace).

**Effets** : log du ratio head/base par projet, moyenné sur les mesures de l’étape ; l’indice d’une étape est la moyenne sur les projets (chaque projet pèse autant). Seules les mesures sur la `ref` actuelle d’un projet du corpus comptent : un projet mis à jour dans `corpus.yml` repart de zéro.

Lancer une mesure à la main : `gh workflow run perf-history.yml --repo orklah/psalm --ref perf-history -f base=<sha> -f head=<sha>`.

Les seuils et les parts du tirage sont en tête de `bin/lib.php` et `bin/pick.php`.

<!-- generated:start -->

_Mis à jour le 2026-12-04 07:35 UTC — 683 mesures, 510/2111 étapes pertinentes mesurées (2245 étapes depuis `7.0.0-beta1`, jusqu’à [`543272dc8e`](https://github.com/vimeo/psalm/commit/543272dc8ee475bcb5c59ff1551135f959160e7d))._

Bruit mesuré (A/A, 14 mesures) : écart-type 0.00 % en mémoire, 0.40 % en temps.

## Régressions confirmées

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures | Raisons |
|---|---|---|---|---|---|---|---|
| [#15530](https://github.com/vimeo/psalm/pull/15530) | 2026-12-01 | Follow taints into the keys written to arrays | +0.7 % | +0.1 % | drupal +11.0 % | [1](https://github.com/orklah/psalm/actions/runs/46685798882) [2](https://github.com/orklah/psalm/actions/runs/46687213194) | mb:drupal |
| [#15529](https://github.com/vimeo/psalm/pull/15529) | 2026-12-01 | Load the stubs of the extensions named in strings and by dependencies | +2.9 % | +0.4 % | webmozarts-assert +16.2 % | [1](https://github.com/orklah/psalm/actions/runs/46680334933) [2](https://github.com/orklah/psalm/actions/runs/46681535481) | mb:doctrine-orm, mb:psl, mb:tempest, mb:webmozarts-assert, mb:guzzle-promises, mb:index |
| [#14966](https://github.com/vimeo/psalm/pull/14966) | 2026-12-01 | Follow the object and keyed stores into the arguments of callables, a… | +1.4 % | +0.5 % | drupal +11.8 % | [1](https://github.com/orklah/psalm/actions/runs/46682929468) [2](https://github.com/orklah/psalm/actions/runs/46684297193) | mb:tempest, mb:drupal, mb:index |
| [#14231](https://github.com/vimeo/psalm/pull/14231) | 2026-12-01 | Load the stub of an extension composer.json doesn't require when the … | +2.2 % | +0.7 % | monolog +14.5 % | [1](https://github.com/orklah/psalm/actions/runs/46665100239) [2](https://github.com/orklah/psalm/actions/runs/46666401147) | mb:doctrine-orm, mb:webmozarts-assert, mb:monolog, mb:index |
| [#15484](https://github.com/vimeo/psalm/pull/15484) | 2026-12-01 | Follow the taints of properties fetched and assigned under names that… | +0.3 % | -0.3 % | wordpress +3.0 % | [1](https://github.com/orklah/psalm/actions/runs/46631818944) [2](https://github.com/orklah/psalm/actions/runs/46632671125) | mb:symfony, mb:wordpress |
| [#13539](https://github.com/vimeo/psalm/pull/13539) | 2026-11-25 | [7.x] Report taint flows after the resolution's fixed point: resoluti… | +0.5 % | -0.1 % | drupal +2.9 % | [1](https://github.com/orklah/psalm/actions/runs/46203573357) [2](https://github.com/orklah/psalm/actions/runs/46203973505) | mb:drupal |
| [#14311](https://github.com/vimeo/psalm/pull/14311) | 2026-11-24 | fix(cast): intval, floatval and doubleval report what the casts report | +0.0 % | +0.3 % | guzzle-promises +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46334713078) [2](https://github.com/orklah/psalm/actions/runs/46335365805) | crash:laravel, crash:symfony, crash:psl, crash:php-parser, crash:tempest, crash:drupal, crash:wordpress |

## À confirmer

Rien en attente.

## Courbes cumulées (étapes mesurées seulement)

Somme des effets des étapes mesurées, moyenne sur les projets (chaque projet pèse autant), en fin de journée.

```mermaid
xychart-beta
    title "Mémoire cumulée depuis 7.0.0-beta1 (%)"
    x-axis ["03-20", "03-21", "03-25", "03-26", "03-27", "03-28", "03-31", "04-04", "04-09", "04-21", "05-03", "05-04", "05-05", "05-06", "05-20", "05-21", "05-22", "05-23", "05-26", "05-29", "06-01", "06-30", "07-04", "07-08", "07-14", "12-04", "12-08", "12-10", "12-23", "12-24", "02-19", "02-20", "03-13", "03-17", "03-18", "03-19", "04-02", "04-15", "06-24", "09-09", "09-10", "09-12", "09-14", "09-15", "09-17", "09-18", "09-21", "09-25", "09-27", "09-28", "09-29", "09-30", "10-01", "10-02", "10-05", "10-06", "10-07", "10-08", "10-09", "10-11", "10-12", "10-13", "10-14", "10-15", "10-16", "10-19", "10-20", "10-22", "10-23", "10-26", "10-27", "10-28", "10-29", "10-30", "10-31", "11-01", "11-02", "11-03", "11-04", "11-05", "11-06", "11-07", "11-08", "11-09", "11-10", "11-11", "11-12", "11-13", "11-14", "11-15", "11-16", "11-17", "11-18", "11-19", "11-20", "11-21", "11-22", "11-23", "11-24", "11-25", "11-26", "11-27", "11-28", "11-29", "11-30", "12-01", "12-02", "12-03"]
    y-axis "%"
    line [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 3.5, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0.01, 0.01, 0.02, 0.05, 0.19, 0.29, 0.33, 0.33, 0.35, 0.36, -3.84, -3.72, -3.73, -3.67, -3.65, -3.44, -3.23, -3.09, -6.1, -5.98, -5.42, -5.38, -4.89, -4.85, -4.73, -4.71, -4.71, -4.6, 3.5, 3.5, 3.5]
```

```mermaid
xychart-beta
    title "Temps cumulé depuis 7.0.0-beta1 (%)"
    x-axis ["03-20", "03-21", "03-25", "03-26", "03-27", "03-28", "03-31", "04-04", "04-09", "04-21", "05-03", "05-04", "05-05", "05-06", "05-20", "05-21", "05-22", "05-23", "05-26", "05-29", "06-01", "06-30", "07-04", "07-08", "07-14", "12-04", "12-08", "12-10", "12-23", "12-24", "02-19", "02-20", "03-13", "03-17", "03-18", "03-19", "04-02", "04-15", "06-24", "09-09", "09-10", "09-12", "09-14", "09-15", "09-17", "09-18", "09-21", "09-25", "09-27", "09-28", "09-29", "09-30", "10-01", "10-02", "10-05", "10-06", "10-07", "10-08", "10-09", "10-11", "10-12", "10-13", "10-14", "10-15", "10-16", "10-19", "10-20", "10-22", "10-23", "10-26", "10-27", "10-28", "10-29", "10-30", "10-31", "11-01", "11-02", "11-03", "11-04", "11-05", "11-06", "11-07", "11-08", "11-09", "11-10", "11-11", "11-12", "11-13", "11-14", "11-15", "11-16", "11-17", "11-18", "11-19", "11-20", "11-21", "11-22", "11-23", "11-24", "11-25", "11-26", "11-27", "11-28", "11-29", "11-30", "12-01", "12-02", "12-03"]
    y-axis "%"
    line [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, -8.44, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0.01, 0.24, -0.17, 0.64, -0.44, -0.14, -3.21, -4.09, -4.02, -6.91, -8.37, -7.35, -10.06, -9.18, -11.26, -11.38, -12.15, -9.98, -8.31, -10.26, -10.92, -10.68, -8.31, -8.9, -10.65, -8.87, -9.26, -10.12, -11.78, -8.44, -8.44, -8.44]
```

| Projet | Ref | Mémoire cumulée | Temps cumulé | Étapes |
|---|---|---|---|---|
| amphp-amp | `73c38b323f` | -29.9 % | -56.5 % | 510 |
| doctrine-orm | `4487f85040` | +7.0 % | +3.2 % | 510 |
| drupal | `2d587c5351` | +18.5 % | -2.1 % | 507 |
| guzzle-promises | `094d0ec418` | +10.3 % | -13.0 % | 510 |
| laravel | `1449bf2410` | +7.2 % | -31.4 % | 507 |
| monolog | `d7059e4c69` | +12.0 % | +13.2 % | 510 |
| php-parser | `9e33da9553` | +0.3 % | -7.9 % | 507 |
| phpunit | `4821376960` | -2.9 % | -7.1 % | 510 |
| psl | `f537759b58` | +1.7 % | +18.6 % | 507 |
| symfony | `bf87b9fa8f` | -1.9 % | +14.9 % | 499 |
| tempest | `8fe1705c91` | +11.2 % | -10.4 % | 507 |
| webmozarts-assert | `8a163706bb` | +28.3 % | -43.2 % | 510 |
| wordpress | `97382397b2` | -4.6 % | +71.4 % | 507 |

## Spans

Mesure directe d’un intervalle, comparée à la somme des étapes mesurées dedans. Un écart au-delà de 1 % (mémoire) ou 5 % (temps) fait mesurer en priorité ses étapes non mesurées.

| Base → head | Étapes | Mémoire (span / étapes) | Temps (span / étapes) | Non mesurées | Run |
|---|---|---|---|---|---|
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`8c1971a8e5`](https://github.com/vimeo/psalm/commit/8c1971a8e58e10c1161875c825dfcc8ac1274b0b) | 1533 | -4.4 % / +3.5 % | +23.4 % / -8.4 % | 960 | [run](https://github.com/orklah/psalm/actions/runs/46712333927) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`8c1971a8e5`](https://github.com/vimeo/psalm/commit/8c1971a8e58e10c1161875c825dfcc8ac1274b0b) | 1533 | -4.4 % / +3.5 % | +21.2 % / -8.4 % | 960 | [run](https://github.com/orklah/psalm/actions/runs/46709563704) |
| [`b912d10024`](https://github.com/vimeo/psalm/commit/b912d10024f0c4a4ae946c2a12c129c577ffff39) → [`f2ccf76759`](https://github.com/vimeo/psalm/commit/f2ccf76759784652b74313def4ac90a9322ffe9a) | 8 | +0.0 % / +0.0 % | -0.3 % / +0.5 % | 3 | [run](https://github.com/orklah/psalm/actions/runs/46656030289) |
| [`87bdf0bf97`](https://github.com/vimeo/psalm/commit/87bdf0bf97dbd76afa338805eba0365c136bf98d) → [`ac9a3f113c`](https://github.com/vimeo/psalm/commit/ac9a3f113ca27c95188ee77e59c451d6f9bb8f5f) | 32 | +0.5 % / +0.2 % | +1.8 % / -0.7 % | 22 | [run](https://github.com/orklah/psalm/actions/runs/46654362264) |
| [`f781eb8bf8`](https://github.com/vimeo/psalm/commit/f781eb8bf87ea393bb409009183f129e7f516e6b) → [`ac725a372e`](https://github.com/vimeo/psalm/commit/ac725a372e399014663a0a9c0c3c4959f71f62ac) | 8 | -0.0 % / +0.0 % | +0.3 % / +0.3 % | 5 | [run](https://github.com/orklah/psalm/actions/runs/46653495354) |
| [`ca21991e6b`](https://github.com/vimeo/psalm/commit/ca21991e6bdea313605e65fbe2ba38007ef7fb2f) → [`2e300e5a09`](https://github.com/vimeo/psalm/commit/2e300e5a09fc947728fdd6d868c3c1e5e9dfb099) | 32 | +0.0 % / +0.0 % | +1.7 % / +1.7 % | 21 | [run](https://github.com/orklah/psalm/actions/runs/46651399316) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`72bd9e531e`](https://github.com/vimeo/psalm/commit/72bd9e531e2c4e8c22b30ac73b7c64cbe9638028) | 1509 | -11.4 % / -4.0 % | +15.9 % / -11.4 % | 960 | [run](https://github.com/orklah/psalm/actions/runs/46646473251) |
| [`4a3bbf4a76`](https://github.com/vimeo/psalm/commit/4a3bbf4a764d2563e738f6c22389e2cef7cd72dd) → [`805b1920d8`](https://github.com/vimeo/psalm/commit/805b1920d8eb7ffeaba7e1b39ddf0d0f187510ff) | 32 | +0.1 % / +0.0 % | +1.4 % / -1.3 % | 24 | [run](https://github.com/orklah/psalm/actions/runs/46616293409) |
| [`1fd62d25f7`](https://github.com/vimeo/psalm/commit/1fd62d25f7ee43fe823ae51a95c0ec3031faff1a) → [`c36a5d5ff3`](https://github.com/vimeo/psalm/commit/c36a5d5ff34315f579c24771472fa1a2b638e461) | 8 | -0.0 % / +0.0 % | -1.3 % / -0.6 % | 5 | [run](https://github.com/orklah/psalm/actions/runs/46611866340) |
| [`d792a9bca4`](https://github.com/vimeo/psalm/commit/d792a9bca46bbe0ee22fbc4dd819a453fcdd11dc) → [`52ec8ca364`](https://github.com/vimeo/psalm/commit/52ec8ca36495612d02b93d08fea5731f6205cf67) | 16 | +0.1 % / +0.0 % | +0.7 % / -0.1 % | 13 | [run](https://github.com/orklah/psalm/actions/runs/46610825205) |
| [`96ac8e649c`](https://github.com/vimeo/psalm/commit/96ac8e649cd99da45ed06c860d06b7be5acc2a27) → [`5f2d5c512f`](https://github.com/vimeo/psalm/commit/5f2d5c512fbe47d90148e1ed2efd0c390b9087aa) | 64 | +0.1 % / -0.0 % | +1.1 % / -0.9 % | 41 | [run](https://github.com/orklah/psalm/actions/runs/46587828280) |
| [`3c8355302c`](https://github.com/vimeo/psalm/commit/3c8355302c1f002dbbc7fb1a2d41f8571337f4d7) → [`6248f70bfc`](https://github.com/vimeo/psalm/commit/6248f70bfc06b353ec450cc43e12d94ec4f788e7) | 16 | +0.1 % / +0.0 % | +0.7 % / -1.0 % | 13 | [run](https://github.com/orklah/psalm/actions/runs/46586488189) |
| [`9fbf3e0272`](https://github.com/vimeo/psalm/commit/9fbf3e0272f0f2dec4771149e618c0a86b9b5644) → [`e141f40d40`](https://github.com/vimeo/psalm/commit/e141f40d40d27ace40387afa8b276006ec11d9ff) | 64 | +0.1 % / +0.1 % | +0.5 % / -0.5 % | 44 | [run](https://github.com/orklah/psalm/actions/runs/46584726621) |
| [`cc638e94f3`](https://github.com/vimeo/psalm/commit/cc638e94f3cadabe928a9908334ec09148ccf3e9) → [`805678eec3`](https://github.com/vimeo/psalm/commit/805678eec35e0a1ddf4b3adb4ea7be52324628a6) | 32 | +0.5 % / +0.2 % | +1.9 % / -0.7 % | 22 | [run](https://github.com/orklah/psalm/actions/runs/46578854169) |
| [`5b51a862c1`](https://github.com/vimeo/psalm/commit/5b51a862c10abb47ed2d3555d560efc627f5fb0b) → [`335580662c`](https://github.com/vimeo/psalm/commit/335580662c07e6147a8788b167785e9a07b94636) | 64 | -3.0 % / -3.0 % | -4.7 % / -4.5 % | 42 | [run](https://github.com/orklah/psalm/actions/runs/46577256325) |
| [`2993237fa4`](https://github.com/vimeo/psalm/commit/2993237fa42b7798cf3dfe1c29e044fdbade205c) → [`4f957459f9`](https://github.com/vimeo/psalm/commit/4f957459f96d7c1ba93eddc68938ef103acb029a) | 32 | +0.1 % / +0.0 % | +1.6 % / +0.3 % | 23 | [run](https://github.com/orklah/psalm/actions/runs/46570765372) |
| [`434758f983`](https://github.com/vimeo/psalm/commit/434758f9832adbf267452c3b95c8a2e3536da0b7) → [`8b0c12394e`](https://github.com/vimeo/psalm/commit/8b0c12394e588fc73748234b6802049fa2ba0500) | 8 | +0.0 % / +0.0 % | +0.0 % / -1.3 % | 4 | [run](https://github.com/orklah/psalm/actions/runs/46568132104) |
| [`637a960b6f`](https://github.com/vimeo/psalm/commit/637a960b6f08faa5c3dd1fa23162e00fc4a1093c) → [`cb5f90344e`](https://github.com/vimeo/psalm/commit/cb5f90344ebe258e003a3b9ec9d2ae2a4f838d5b) | 8 | -0.0 % / -0.0 % | -0.0 % / -0.2 % | 6 | [run](https://github.com/orklah/psalm/actions/runs/46558707244) |
| [`c7971d9557`](https://github.com/vimeo/psalm/commit/c7971d9557583a004255053c66acac419d5f5370) → [`8d3ca2036c`](https://github.com/vimeo/psalm/commit/8d3ca2036ca89ee271e1fd288e34a8f9d1c038ae) | 32 | +0.1 % / +0.0 % | +1.1 % / -0.6 % | 23 | [run](https://github.com/orklah/psalm/actions/runs/46555147006) |
| [`81acf71bc7`](https://github.com/vimeo/psalm/commit/81acf71bc7acf653585a288137b69505548cc9c9) → [`472dc11acf`](https://github.com/vimeo/psalm/commit/472dc11acf181497607d1b7ea55cabf0d6d7dc5d) | 16 | -3.1 % / -3.1 % | -1.8 % / -3.4 % | 9 | [run](https://github.com/orklah/psalm/actions/runs/46553723819) |

## Plus fortes hausses de mémoire

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#15529](https://github.com/vimeo/psalm/pull/15529) | 2026-12-01 | Load the stubs of the extensions named in strings and by dependencies | +2.9 % | +0.4 % | webmozarts-assert +16.2 % | [1](https://github.com/orklah/psalm/actions/runs/46680334933) [2](https://github.com/orklah/psalm/actions/runs/46681535481) |
| [#14231](https://github.com/vimeo/psalm/pull/14231) | 2026-12-01 | Load the stub of an extension composer.json doesn't require when the … | +2.2 % | +0.7 % | monolog +14.5 % | [1](https://github.com/orklah/psalm/actions/runs/46665100239) [2](https://github.com/orklah/psalm/actions/runs/46666401147) |
| [#14966](https://github.com/vimeo/psalm/pull/14966) | 2026-12-01 | Follow the object and keyed stores into the arguments of callables, a… | +1.4 % | +0.5 % | drupal +11.8 % | [1](https://github.com/orklah/psalm/actions/runs/46682929468) [2](https://github.com/orklah/psalm/actions/runs/46684297193) |
| [#15530](https://github.com/vimeo/psalm/pull/15530) | 2026-12-01 | Follow taints into the keys written to arrays | +0.7 % | +0.1 % | drupal +11.0 % | [1](https://github.com/orklah/psalm/actions/runs/46685798882) [2](https://github.com/orklah/psalm/actions/runs/46687213194) |
| [#13539](https://github.com/vimeo/psalm/pull/13539) | 2026-11-25 | [7.x] Report taint flows after the resolution's fixed point: resoluti… | +0.5 % | -0.1 % | drupal +2.9 % | [1](https://github.com/orklah/psalm/actions/runs/46203573357) [2](https://github.com/orklah/psalm/actions/runs/46203973505) |
| [#14683](https://github.com/vimeo/psalm/pull/14683) | 2026-11-23 | Report the extensions the PHP 8.6 stub image doesn't build yet | +0.4 % | +1.0 % | amphp-amp +1.8 % | [1](https://github.com/orklah/psalm/actions/runs/46394869801) |
| [#15484](https://github.com/vimeo/psalm/pull/15484) | 2026-12-01 | Follow the taints of properties fetched and assigned under names that… | +0.3 % | -0.3 % | wordpress +3.0 % | [1](https://github.com/orklah/psalm/actions/runs/46631818944) [2](https://github.com/orklah/psalm/actions/runs/46632671125) |
| [#15527](https://github.com/vimeo/psalm/pull/15527) | 2026-12-01 | Don't take what an object's construction gave for all it can hold in … | +0.2 % | +0.6 % | webmozarts-assert +0.4 % | [1](https://github.com/orklah/psalm/actions/runs/46672805656) |
| [#14957](https://github.com/vimeo/psalm/pull/14957) | 2026-12-01 | Enter the overrides specialized by call with a specialization of each… | +0.2 % | -0.1 % | tempest +1.1 % | [1](https://github.com/orklah/psalm/actions/runs/46668981526) |
| [#15488](https://github.com/vimeo/psalm/pull/15488) | 2026-12-01 | Treat what filter_input(), getallheaders() and other request function… | +0.1 % | +0.3 % | drupal +1.3 % | [1](https://github.com/orklah/psalm/actions/runs/46620525296) |
| [#14177](https://github.com/vimeo/psalm/pull/14177) | 2026-11-19 | Read a dynamic property as what the object holds under its name | +0.1 % | +0.4 % | laravel +1.1 % | [1](https://github.com/orklah/psalm/actions/runs/46349024820) |
| [#12921](https://github.com/vimeo/psalm/pull/12921) | 2026-11-07 | feat(stubs): substr of a non-empty-string from its start is non-empty | +0.1 % | +0.1 % | wordpress +1.5 % | [1](https://github.com/orklah/psalm/actions/runs/46563611884) |
| [#14598](https://github.com/vimeo/psalm/pull/14598) | 2026-11-22 | ⭐️ Support star projection `*` in generic type arguments | +0.1 % | +0.8 % | laravel +1.1 % | [1](https://github.com/orklah/psalm/actions/runs/46557948360) |
| [#15205](https://github.com/vimeo/psalm/pull/15205) | 2026-12-01 | Report a value after a literal URL start again once text is put befor… | +0.1 % | +0.4 % | laravel +0.3 % | [1](https://github.com/orklah/psalm/actions/runs/46630865371) |
| [#13112](https://github.com/vimeo/psalm/pull/13112) | 2026-11-18 | fix(taint): link the arguments after the first one a variadic collect… | +0.1 % | -0.1 % | drupal +0.4 % | [1](https://github.com/orklah/psalm/actions/runs/46367331492) |

## Plus fortes baisses de mémoire

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13536](https://github.com/vimeo/psalm/pull/13536) | 2026-11-13 | [7.x] Keep taint graph nodes as compact rows: worker results ~600 MB … | -4.2 % | +4.2 % | webmozarts-assert +1.2 % | [1](https://github.com/orklah/psalm/actions/runs/46199173542) [2](https://github.com/orklah/psalm/actions/runs/46199587894) [3](https://github.com/orklah/psalm/actions/runs/46217627295) |
| [#14464](https://github.com/vimeo/psalm/pull/14464) | 2026-11-21 | Date native symbols from a generated dictionary instead of loading ev… | -3.1 % | -2.6 % | drupal +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46695089529) |
| [#15511](https://github.com/vimeo/psalm/pull/15511) | 2026-12-01 | Give back the taints escapes removed to what builtins decode | -0.2 % | -0.3 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46659235956) |
| [#14979](https://github.com/vimeo/psalm/pull/14979) | 2026-11-25 | fix(taint): an unpacked element no longer taints the parameter of ano… | -0.1 % | +0.2 % | psl +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46279923400) |
| [#13651](https://github.com/vimeo/psalm/pull/13651) | 2026-11-19 | Report a sink of a variadic parameter once for an argument after its … | -0.1 % | -0.0 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46329465177) |
| [#15485](https://github.com/vimeo/psalm/pull/15485) | 2026-12-01 | Report a value after a literal URL start again once a builtin cuts th… | -0.0 % | -0.2 % | wordpress +0.2 % | [1](https://github.com/orklah/psalm/actions/runs/46623358774) |
| [#13824](https://github.com/vimeo/psalm/pull/13824) | 2026-11-15 | Apply loop conditions only where they hold | -0.0 % | -0.0 % | wordpress +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46416420579) |
| [#15119](https://github.com/vimeo/psalm/pull/15119) | 2026-11-26 | Locate docblock issues on the tag's line when the node has no doc com… | -0.0 % | -0.4 % | amphp-amp -0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46400748563) |
| [`fa80ab542b`](https://github.com/vimeo/psalm/commit/fa80ab542b28cb269a9bda6b3f48f1af4e8f49d5) | 2026-11-25 | Update the files composer build generates | -0.0 % | +0.3 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46231574514) |
| [#13240](https://github.com/vimeo/psalm/pull/13240) | 2026-11-13 | Perf: analyse an inherited constructor once per subclass (-5 to -9 % … | -0.0 % | -2.7 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46571435894) |
| [#15494](https://github.com/vimeo/psalm/pull/15494) | 2026-11-30 | Fix taint flows of @psalm-taint-specialize objects through temporary … | -0.0 % | -0.8 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46512301601) |
| [`c40495e6db`](https://github.com/vimeo/psalm/commit/c40495e6dbde08a028f846f6a88670ae8fba2142) | 2026-11-30 | Perf: Tokenize type names in runs (#15473) | -0.0 % | +0.1 % | laravel -0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46405614841) |
| [`6f56332ec9`](https://github.com/vimeo/psalm/commit/6f56332ec9761080b9c17aee40badde56e4d5727) | 2026-11-26 | Skip the narrowed-variable check for variables that don't mention it … | -0.0 % | -1.3 % | guzzle-promises +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46351347267) |
| [#12547](https://github.com/vimeo/psalm/pull/12547) | 2026-11-13 | Fix: method with an unknown parameter class is analysed when its file… | -0.0 % | +0.5 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46216517854) |
| [#14039](https://github.com/vimeo/psalm/pull/14039) | 2026-11-17 | Keep a mixed variable mixed after an if that only wrote its offsets | -0.0 % | +0.3 % | drupal +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46394065899) |

## Plus fortes hausses de temps

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13536](https://github.com/vimeo/psalm/pull/13536) | 2026-11-13 | [7.x] Keep taint graph nodes as compact rows: worker results ~600 MB … | -4.2 % | +4.2 % | webmozarts-assert +1.2 % | [1](https://github.com/orklah/psalm/actions/runs/46199173542) [2](https://github.com/orklah/psalm/actions/runs/46199587894) [3](https://github.com/orklah/psalm/actions/runs/46217627295) |
| [#14400](https://github.com/vimeo/psalm/pull/14400) | 2026-11-20 | Report escaped values placed where their escaping doesn't protect them | +0.1 % | +3.2 % | webmozarts-assert +0.4 % | [1](https://github.com/orklah/psalm/actions/runs/46338717844) [2](https://github.com/orklah/psalm/actions/runs/46369189075) [3](https://github.com/orklah/psalm/actions/runs/46370038690) |
| [#14994](https://github.com/vimeo/psalm/pull/14994) | 2026-11-25 | Fix the template a class-string<T>\|T parameter binds from a class str… | +0.0 % | +1.5 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46280881331) |
| [#14167](https://github.com/vimeo/psalm/pull/14167) | 2026-11-19 | Forget the memoized results of the methods of an object when one of i… | +0.0 % | +1.2 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46315125456) |
| [#14450](https://github.com/vimeo/psalm/pull/14450) | 2026-11-23 | fix(loops): a property read in a loop feeds the property assigned fro… | +0.0 % | +1.1 % | wordpress +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46425081837) |
| [#15124](https://github.com/vimeo/psalm/pull/15124) | 2026-11-26 | Keep side effects when the UnusedVariable fixer removes an assignment | +0.0 % | +1.0 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46540746434) |
| [#14683](https://github.com/vimeo/psalm/pull/14683) | 2026-11-23 | Report the extensions the PHP 8.6 stub image doesn't build yet | +0.4 % | +1.0 % | amphp-amp +1.8 % | [1](https://github.com/orklah/psalm/actions/runs/46394869801) |
| [#14456](https://github.com/vimeo/psalm/pull/14456) | 2026-11-24 | fix(loops): a break that forgot a narrowed property or offset forgets… | +0.0 % | +1.0 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46236174273) |
| [#14703](https://github.com/vimeo/psalm/pull/14703) | 2026-11-23 | Share the steps instance and static method calls have in common (expe… | +0.0 % | +1.0 % | webmozarts-assert +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46649760969) |
| [#15512](https://github.com/vimeo/psalm/pull/15512) | 2026-12-01 | Pass the taints of magic calls through __call() and __callStatic() | +0.1 % | +1.0 % | laravel +0.7 % | [1](https://github.com/orklah/psalm/actions/runs/46670254132) |
| [#15518](https://github.com/vimeo/psalm/pull/15518) | 2026-12-01 | Cut long results of the MCP server's psalm_check, and stop all the pr… | +0.0 % | +0.9 % | tempest +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46676744974) |
| [#13127](https://github.com/vimeo/psalm/pull/13127) | 2026-11-08 | fix(args): report unpacking a union of an array and a non-iterable ty… | +0.0 % | +0.8 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46598053590) |
| [#15181](https://github.com/vimeo/psalm/pull/15181) | 2026-11-27 | Keep the type of a variable defined in a loop that may not run or onl… | +0.0 % | +0.8 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46614739837) |
| [#14598](https://github.com/vimeo/psalm/pull/14598) | 2026-11-22 | ⭐️ Support star projection `*` in generic type arguments | +0.1 % | +0.8 % | laravel +1.1 % | [1](https://github.com/orklah/psalm/actions/runs/46557948360) |
| [#12827](https://github.com/vimeo/psalm/pull/12827) | 2026-11-08 | fix(properties): a property typed with an imported alias is invariant… | +0.0 % | +0.8 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46260287447) |

## Dernières mesures

| Date (UTC) | Type | Base → head | Mémoire | Temps | Verdict | Run |
|---|---|---|---|---|---|---|
| 2026-12-01 18:25:29 | span (since 7.0.0) | [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`8c1971a8e5`](https://github.com/vimeo/psalm/commit/8c1971a8e58e10c1161875c825dfcc8ac1274b0b) | -4.4 % | +23.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46712333927) |
| 2026-12-01 18:14:00 | step (inside an unexplained span) | [`e43ed8828e`](https://github.com/vimeo/psalm/commit/e43ed8828e1b20e5950927aedf06a25203d541a6) → [`0f76a0e1ff`](https://github.com/vimeo/psalm/commit/0f76a0e1fffcd5b027a5a6a446703d5d5f3a9c6a) | +0.0 % | -0.5 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46711472015) |
| 2026-12-01 18:09:33 | span (since 7.0.0) | [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`8c1971a8e5`](https://github.com/vimeo/psalm/commit/8c1971a8e58e10c1161875c825dfcc8ac1274b0b) | -4.4 % | +21.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46709563704) |
| 2026-12-01 17:59:37 | step (inside an unexplained span) | [`71009f7c56`](https://github.com/vimeo/psalm/commit/71009f7c56de3fadf3b00283f1432cc5e443b6a8) → [`fce995990f`](https://github.com/vimeo/psalm/commit/fce995990f42b247fb33fb36c8f99a1f51f274a0) | -0.0 % | -0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46707593055) |
| 2026-12-01 17:49:16 | control (repeat a measured step) | [`a65052e8a1`](https://github.com/vimeo/psalm/commit/a65052e8a132893a74b880f06547379838b37d2f) → [`a37506631d`](https://github.com/vimeo/psalm/commit/a37506631deba661a295ddfdd03e4d298ff3f316) | +0.0 % | -0.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46705495872) |
| 2026-12-01 17:38:22 | control (repeat a measured step) | [`09dabd85f1`](https://github.com/vimeo/psalm/commit/09dabd85f1b4d062d91476a9f5cfd34df36c9881) → [`839e1ce7fc`](https://github.com/vimeo/psalm/commit/839e1ce7fc79c29d514247effa2e77901079cdae) | -0.0 % | +0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46704364840) |
| 2026-12-01 17:32:33 | step (random unmeasured step) | [`624d1384ef`](https://github.com/vimeo/psalm/commit/624d1384ef0cce0debaea8cacf180a5a8b86f5a2) → [`6f5b669787`](https://github.com/vimeo/psalm/commit/6f5b6697870200dc8d5a6a1bad9bd7d8a94d1a93) | +0.0 % | +0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46703304447) |
| 2026-12-01 17:27:09 | step (inside an unexplained span) | [`12c173a84b`](https://github.com/vimeo/psalm/commit/12c173a84b34e74148ff4cb57628fcce2891dc61) → [`a74f4c65a4`](https://github.com/vimeo/psalm/commit/a74f4c65a4df38c086130f52b80047bea0deeda8) | +0.0 % | -0.6 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46702316069) |
| 2026-12-01 17:22:03 | step (random unmeasured step) | [`86d44c12e2`](https://github.com/vimeo/psalm/commit/86d44c12e29d8a9e878ba8ef2af89249c9dff422) → [`4109a54a9f`](https://github.com/vimeo/psalm/commit/4109a54a9feb531c5d4d40053a10e0fd3fe83efe) | +0.0 % | -0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46701156199) |
| 2026-12-01 17:16:13 | step (inside an unexplained span) | [`ba6435309a`](https://github.com/vimeo/psalm/commit/ba6435309adc1c6436e3cd14108a5236bb150bd4) → [`2da2040e23`](https://github.com/vimeo/psalm/commit/2da2040e23d8b54e61be22618bd53517b6bd43df) | +0.0 % | -0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46700161546) |
| 2026-12-01 17:11:08 | step (inside an unexplained span) | [`79dc50feb9`](https://github.com/vimeo/psalm/commit/79dc50feb93e8f0aacf22a7c36397307209f427a) → [`121270ca08`](https://github.com/vimeo/psalm/commit/121270ca08c92a54ab57ea730e30dfed6c658cca) | -0.0 % | -0.6 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46699076045) |
| 2026-12-01 17:05:42 | step (random unmeasured step) | [`b40f8f4368`](https://github.com/vimeo/psalm/commit/b40f8f436870f755ccbaa1f171ddb4ae3651de4a) → [`aa15c367ef`](https://github.com/vimeo/psalm/commit/aa15c367ef91907f5e5ecf526044199bae8b6c0d) | -0.0 % | +0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46697979431) |
| 2026-12-01 17:00:14 | step (inside an unexplained span) | [`cccde6d3ed`](https://github.com/vimeo/psalm/commit/cccde6d3edc341e6e2e00502b5f2c528ebbbb5d5) → [`7699f4efa6`](https://github.com/vimeo/psalm/commit/7699f4efa6d46a6aa325e88e821dbb5ec8e0b7fc) | +0.0 % | +0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46696515075) |
| 2026-12-01 16:52:50 | step (inside an unexplained span) | [`81acf71bc7`](https://github.com/vimeo/psalm/commit/81acf71bc7acf653585a288137b69505548cc9c9) → [`0ae0b17baa`](https://github.com/vimeo/psalm/commit/0ae0b17baacde46c14631260b170053accd11c64) | -3.1 % | -2.6 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46695089529) |
| 2026-12-01 16:45:37 | step (inside an unexplained span) | [`2d63715dd0`](https://github.com/vimeo/psalm/commit/2d63715dd02192d8dd55f5cfa5f69c4ad2b5eb0b) → [`acbc5380bc`](https://github.com/vimeo/psalm/commit/acbc5380bcf0c470ce1b54cd2b315371d1febc37) | -0.0 % | -0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46693821683) |
| 2026-12-01 16:39:22 | step (new merge) | [`91f587df89`](https://github.com/vimeo/psalm/commit/91f587df89c4632c05b9c584b01b4c1ddfd501ef) → [`c614210265`](https://github.com/vimeo/psalm/commit/c614210265e92f8dba7c3baf03d2ee7a651636db) | +0.0 % | +0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46692475563) |
| 2026-12-01 16:32:42 | step (new merge) | [`0113a4d416`](https://github.com/vimeo/psalm/commit/0113a4d416a77021dbb423bf8fccc4dfac97da72) → [`990579631c`](https://github.com/vimeo/psalm/commit/990579631cd6db6d44719d070b6b5b94075699bd) | -0.0 % | +0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46691076740) |
| 2026-12-01 16:25:52 | step (new merge) | [`990579631c`](https://github.com/vimeo/psalm/commit/990579631cd6db6d44719d070b6b5b94075699bd) → [`4fc4bf70d6`](https://github.com/vimeo/psalm/commit/4fc4bf70d6258a3f9cb33a60075cec3574410619) | +0.0 % | -0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46689786393) |
| 2026-12-01 16:19:30 | step (new merge) | [`e82e49f488`](https://github.com/vimeo/psalm/commit/e82e49f4884723f53073dc3f61fdddfb23738dd1) → [`8c1971a8e5`](https://github.com/vimeo/psalm/commit/8c1971a8e58e10c1161875c825dfcc8ac1274b0b) | -0.0 % | -0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46688612299) |
| 2026-12-01 16:13:39 | confirm (confirm mb:drupal) | [`5d4aaa7f31`](https://github.com/vimeo/psalm/commit/5d4aaa7f31385ec7598b9fe3a99f347766bfef6c) → [`e82e49f488`](https://github.com/vimeo/psalm/commit/e82e49f4884723f53073dc3f61fdddfb23738dd1) | +0.7 % | +0.1 % | fail | [run](https://github.com/orklah/psalm/actions/runs/46687213194) |

<!-- generated:end -->
