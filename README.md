# Historique des perfs de Psalm master

Mesure en continu les étapes de l’historique first-parent de `vimeo/psalm` master depuis `7.0.0` (surtout des merges de PR), chacune contre son premier parent, avec le harness `bin/perf` de vimeo/psalm master (même corpus, base et head côte à côte sur le même runner). Les résultats s’accumulent dans `data/`, la chronologie est dans `timeline.json` et ci-dessous.

## Fonctionnement

`.github/workflows/perf-history.yml` tourne en continu, une seule mesure à la fois (groupe de concurrence `perf-history`) : chaque run enregistré relance le suivant, et un cron toutes les 5 minutes reprend la main si la chaîne s’arrête. `bin/pick.php` choisit quoi mesurer, dans cet ordre :

1. **confirm** : une étape suspecte sur une seule mesure est re-mesurée (jusqu’à 4 fois) ;
2. **queued** : les entrées de `queue.json`, dans l’ordre, chacune jusqu’à `times` mesures (2 par défaut). `head` seul mesure une étape contre son premier parent, `base` + `head` un intervalle. Une entrée servie peut rester dans le fichier ;
3. **step (new merge)** : les étapes non mesurées des dernières 6 h, la plus récente d’abord (pour alerter vite sur les nouveaux merges ; au-delà, elles rejoignent le tirage) ;
4. tirage aléatoire :
   - 7 % **control** : re-mesure d’une étape déjà mesurée ;
   - 3 % **aa** : le même commit des deux côtés, pour mesurer le bruit ;
   - 15 % **span** : un intervalle de 8 à 64 étapes, ou tout depuis `7.0.0` (une fois sur cinq) ;
   - sinon **step** : une étape non mesurée, prise 6 fois sur 10 dans un span dont les étapes mesurées n’expliquent pas l’écart.

**Versions figées** : tout l’historique tourne en PHP 8.5 (des commits de mi-novembre plantent en 8.6 sur la dépréciation de `SORT_LOCALE_STRING`), et le corpus (projets et leurs `ref`) est toujours celui de `bin/perf/corpus.yml` sur master au moment du run, quel que soit l’âge des commits mesurés. Les dépendances de Psalm comme celles des projets sont résolues au moment du run, les mêmes pour base et head (sauf si le `composer.json` de Psalm diffère entre les deux).

Les étapes qui ne touchent que `docs/`, `tests/`, `.github/`, `.agents/`, `skills/`, `bin/perf/` ou des `.md` sont ignorées.

**Raisons d’alerte** (sur une mesure) : un projet à plus de +2 % de mémoire Psalm, la moyenne des projets à plus de +1 % de mémoire ou +5 % de temps, ou head qui plante ou dépasse le temps alors que base passe. Une raison est **confirmée** quand elle apparaît sur au moins 2 mesures et sur la majorité ; le workflow ouvre alors une issue sur ce fork (une par étape, `alerted.json` garde la trace).

**Effets** : log du ratio head/base par projet, moyenné sur les mesures de l’étape ; l’indice d’une étape est la moyenne sur les projets (chaque projet pèse autant). Seules les mesures sur la `ref` actuelle d’un projet du corpus comptent : un projet mis à jour dans `corpus.yml` repart de zéro.

Lancer une mesure à la main : `gh workflow run perf-history.yml --repo orklah/psalm --ref perf-history -f base=<sha> -f head=<sha>`.

Les seuils et les parts du tirage sont en tête de `bin/lib.php` et `bin/pick.php`.

<!-- generated:start -->

_Mis à jour le 2026-11-29 05:07 UTC — 70 mesures, 37/1373 étapes pertinentes mesurées (1434 étapes depuis `7.0.0`, jusqu’à [`a04057e888`](https://github.com/vimeo/psalm/commit/a04057e888a9dbe29d4f9213b78385d56dc4f37a))._

Bruit mesuré (A/A, 2 mesures) : écart-type 0.00 % en mémoire, 0.22 % en temps.

## Régressions confirmées

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures | Raisons |
|---|---|---|---|---|---|---|---|
| [#13539](https://github.com/vimeo/psalm/pull/13539) | 2026-11-25 | [7.x] Report taint flows after the resolution's fixed point: resoluti… | +0.5 % | -0.1 % | drupal +2.9 % | [1](https://github.com/orklah/psalm/actions/runs/46203573357) [2](https://github.com/orklah/psalm/actions/runs/46203973505) | mb:drupal |

## À confirmer

Rien en attente.

## Courbes cumulées (étapes mesurées seulement)

Somme des effets des étapes mesurées, moyenne sur les projets (chaque projet pèse autant), en fin de journée.

```mermaid
xychart-beta
    title "Mémoire cumulée depuis 7.0.0 (%)"
    x-axis ["11-02", "11-03", "11-04", "11-05", "11-06", "11-07", "11-08", "11-09", "11-10", "11-11", "11-12", "11-13", "11-14", "11-15", "11-16", "11-17", "11-18", "11-19", "11-20", "11-21", "11-22", "11-23", "11-24", "11-25", "11-26", "11-27", "11-28", "11-29"]
    y-axis "%"
    line [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, -4.16, -4.16, -4.16, -4.16, -4.16, -4.16, -4.16, -4.15, -4.15, -4.15, -4.15, -4.15, -3.65, -3.65, -3.65, -3.65, -3.64]
```

```mermaid
xychart-beta
    title "Temps cumulé depuis 7.0.0 (%)"
    x-axis ["11-02", "11-03", "11-04", "11-05", "11-06", "11-07", "11-08", "11-09", "11-10", "11-11", "11-12", "11-13", "11-14", "11-15", "11-16", "11-17", "11-18", "11-19", "11-20", "11-21", "11-22", "11-23", "11-24", "11-25", "11-26", "11-27", "11-28", "11-29"]
    y-axis "%"
    line [0, 0, 0, 0, 0, 0.04, -0.29, 0.1, 0.1, 0.93, 0.93, 5.59, 4.93, 5.53, 5.53, 5.53, 5.53, 5.53, 5.19, 5.05, 5.05, 5.05, 6.19, 6.07, 6.07, 6.07, 5.09, 6.84]
```

| Projet | Ref | Mémoire cumulée | Temps cumulé | Étapes |
|---|---|---|---|---|
| amphp-amp | `73c38b323f` | -0.3 % | +0.3 % | 37 |
| doctrine-orm | `4487f85040` | -6.7 % | +4.8 % | 37 |
| drupal | `2d587c5351` | -4.7 % | +3.2 % | 37 |
| guzzle-promises | `094d0ec418` | -0.8 % | +9.5 % | 37 |
| laravel | `1449bf2410` | -2.9 % | +0.9 % | 37 |
| monolog | `d7059e4c69` | -3.4 % | +5.5 % | 37 |
| php-parser | `9e33da9553` | -3.2 % | +20.8 % | 37 |
| phpunit | `4821376960` | -3.7 % | +10.7 % | 37 |
| psl | `f537759b58` | -2.1 % | +14.4 % | 37 |
| symfony | `bf87b9fa8f` | -8.0 % | +6.3 % | 29 |
| tempest | `8fe1705c91` | -0.8 % | +1.8 % | 37 |
| webmozarts-assert | `8a163706bb` | +1.3 % | +1.3 % | 37 |
| wordpress | `97382397b2` | -11.8 % | +12.7 % | 37 |

## Spans

Mesure directe d’un intervalle, comparée à la somme des étapes mesurées dedans. Un écart au-delà de 1 % (mémoire) ou 5 % (temps) fait mesurer en priorité ses étapes non mesurées.

| Base → head | Étapes | Mémoire (span / étapes) | Temps (span / étapes) | Non mesurées | Run |
|---|---|---|---|---|---|
| [`4469b8569d`](https://github.com/vimeo/psalm/commit/4469b8569d7ecf713b034da6bc71583e7781fa6e) → [`fdaf68d911`](https://github.com/vimeo/psalm/commit/fdaf68d91103c5e1c9203c36bd6536bac6acdce7) | 32 | +0.1 % / +0.0 % | +0.5 % / -0.4 % | 31 | [run](https://github.com/orklah/psalm/actions/runs/46225949565) |
| [`b5ea40db59`](https://github.com/vimeo/psalm/commit/b5ea40db593f3acc7a4a20cc1a9bd338ce3bd405) → [`50b544001a`](https://github.com/vimeo/psalm/commit/50b544001a08bf4ccc52abfb75b92d8761932be5) | 8 | +0.0 % / +0.0 % | -0.2 % / +0.0 % | 8 | [run](https://github.com/orklah/psalm/actions/runs/46224410703) |
| [`f9c2a56b71`](https://github.com/vimeo/psalm/commit/f9c2a56b71efcadd0c05658f6fb5b38bf9b0ee29) → [`306b998fcd`](https://github.com/vimeo/psalm/commit/306b998fcd46b5ac90d9edb3b000f698ff0b631b) | 32 | -0.0 % / +0.0 % | +0.6 % / +0.3 % | 29 | [run](https://github.com/orklah/psalm/actions/runs/46220662124) |
| [`8033ab13b4`](https://github.com/vimeo/psalm/commit/8033ab13b4e496324b5b107a1a9dbf9acc950879) → [`7320ad4dc8`](https://github.com/vimeo/psalm/commit/7320ad4dc8925074699366814eeef1abc4cb9e13) | 32 | +0.1 % / +0.0 % | -0.5 % / -0.2 % | 30 | [run](https://github.com/orklah/psalm/actions/runs/46216941885) |
| [`12b26e8a5f`](https://github.com/vimeo/psalm/commit/12b26e8a5fd15ddc70523877367539ab0a7e1c3b) → [`0d31b05c3b`](https://github.com/vimeo/psalm/commit/0d31b05c3bb0a99c3af9f5e8dd12761314d812fd) | 8 | +0.0 % / +0.0 % | +0.6 % / +0.0 % | 8 | [run](https://github.com/orklah/psalm/actions/runs/46215619936) |
| [`e9918269e6`](https://github.com/vimeo/psalm/commit/e9918269e6dbf9cfc8ea3cdfaf41a929515d07dc) → [`a7ac8403d5`](https://github.com/vimeo/psalm/commit/a7ac8403d50a1b90bc59d90b4057498ec340f83e) | 10 | +0.0 % / -0.0 % | -0.6 % / -1.0 % | 5 | [run](https://github.com/orklah/psalm/actions/runs/46212547889) |
| [`e9918269e6`](https://github.com/vimeo/psalm/commit/e9918269e6dbf9cfc8ea3cdfaf41a929515d07dc) → [`a7ac8403d5`](https://github.com/vimeo/psalm/commit/a7ac8403d50a1b90bc59d90b4057498ec340f83e) | 10 | +0.0 % / -0.0 % | -0.9 % / -1.0 % | 5 | [run](https://github.com/orklah/psalm/actions/runs/46212068202) |
| [`c2994e8cb1`](https://github.com/vimeo/psalm/commit/c2994e8cb18ad2ed532d72e4b95eb969639d5af3) → [`e9918269e6`](https://github.com/vimeo/psalm/commit/e9918269e6dbf9cfc8ea3cdfaf41a929515d07dc) | 130 | +0.3 % / +0.0 % | +2.6 % / +0.0 % | 125 | [run](https://github.com/orklah/psalm/actions/runs/46211667956) |
| [`c2994e8cb1`](https://github.com/vimeo/psalm/commit/c2994e8cb18ad2ed532d72e4b95eb969639d5af3) → [`e9918269e6`](https://github.com/vimeo/psalm/commit/e9918269e6dbf9cfc8ea3cdfaf41a929515d07dc) | 130 | +0.3 % / +0.0 % | +1.6 % / +0.0 % | 125 | [run](https://github.com/orklah/psalm/actions/runs/46211223711) |
| [`c55cedc048`](https://github.com/vimeo/psalm/commit/c55cedc048aa9f2e8add0a6e4fd2754265f2837c) → [`c2994e8cb1`](https://github.com/vimeo/psalm/commit/c2994e8cb18ad2ed532d72e4b95eb969639d5af3) | 201 | +0.2 % / +0.5 % | +4.3 % / +1.0 % | 182 | [run](https://github.com/orklah/psalm/actions/runs/46210812795) |
| [`c55cedc048`](https://github.com/vimeo/psalm/commit/c55cedc048aa9f2e8add0a6e4fd2754265f2837c) → [`c2994e8cb1`](https://github.com/vimeo/psalm/commit/c2994e8cb18ad2ed532d72e4b95eb969639d5af3) | 201 | +0.2 % / +0.5 % | +5.1 % / +1.0 % | 182 | [run](https://github.com/orklah/psalm/actions/runs/46210373177) |
| [`11ded6cb8d`](https://github.com/vimeo/psalm/commit/11ded6cb8dae91ced2889895a9ae4231ec178cc2) → [`c55cedc048`](https://github.com/vimeo/psalm/commit/c55cedc048aa9f2e8add0a6e4fd2754265f2837c) | 152 | -0.0 % / +0.0 % | +2.8 % / +0.0 % | 148 | [run](https://github.com/orklah/psalm/actions/runs/46209607719) |
| [`11ded6cb8d`](https://github.com/vimeo/psalm/commit/11ded6cb8dae91ced2889895a9ae4231ec178cc2) → [`c55cedc048`](https://github.com/vimeo/psalm/commit/c55cedc048aa9f2e8add0a6e4fd2754265f2837c) | 152 | -0.0 % / +0.0 % | +1.7 % / +0.0 % | 148 | [run](https://github.com/orklah/psalm/actions/runs/46208924702) |
| [`9e0d0f88bc`](https://github.com/vimeo/psalm/commit/9e0d0f88bc0a4233357a9aeb4b32da060644e196) → [`11ded6cb8d`](https://github.com/vimeo/psalm/commit/11ded6cb8dae91ced2889895a9ae4231ec178cc2) | 155 | -6.8 % / +0.0 % | -2.7 % / -0.5 % | 144 | [run](https://github.com/orklah/psalm/actions/runs/46208197715) |
| [`9e0d0f88bc`](https://github.com/vimeo/psalm/commit/9e0d0f88bc0a4233357a9aeb4b32da060644e196) → [`11ded6cb8d`](https://github.com/vimeo/psalm/commit/11ded6cb8dae91ced2889895a9ae4231ec178cc2) | 155 | -6.8 % / +0.0 % | -3.1 % / -0.5 % | 144 | [run](https://github.com/orklah/psalm/actions/runs/46207366069) |
| [`4303c7dbbc`](https://github.com/vimeo/psalm/commit/4303c7dbbc23efaac3d988707b4acf4d5508a9cc) → [`9e0d0f88bc`](https://github.com/vimeo/psalm/commit/9e0d0f88bc0a4233357a9aeb4b32da060644e196) | 213 | +0.8 % / +0.0 % | +5.2 % / +0.6 % | 207 | [run](https://github.com/orklah/psalm/actions/runs/46206723448) |
| [`4303c7dbbc`](https://github.com/vimeo/psalm/commit/4303c7dbbc23efaac3d988707b4acf4d5508a9cc) → [`9e0d0f88bc`](https://github.com/vimeo/psalm/commit/9e0d0f88bc0a4233357a9aeb4b32da060644e196) | 213 | +0.8 % / +0.0 % | +5.6 % / +0.6 % | 207 | [run](https://github.com/orklah/psalm/actions/runs/46206091426) |
| [`5ae5547150`](https://github.com/vimeo/psalm/commit/5ae5547150b3b097f8027e64770abaf1a5ef761c) → [`4303c7dbbc`](https://github.com/vimeo/psalm/commit/4303c7dbbc23efaac3d988707b4acf4d5508a9cc) | 104 | -6.0 % / -4.2 % | +0.9 % / +4.0 % | 93 | [run](https://github.com/orklah/psalm/actions/runs/46205711543) |
| [`5ae5547150`](https://github.com/vimeo/psalm/commit/5ae5547150b3b097f8027e64770abaf1a5ef761c) → [`4303c7dbbc`](https://github.com/vimeo/psalm/commit/4303c7dbbc23efaac3d988707b4acf4d5508a9cc) | 104 | -6.0 % / -4.2 % | +0.6 % / +4.0 % | 93 | [run](https://github.com/orklah/psalm/actions/runs/46205288230) |
| [`9c011f73d6`](https://github.com/vimeo/psalm/commit/9c011f73d6b19042c929a78fbd8e8d5f8d6f891a) → [`5ae5547150`](https://github.com/vimeo/psalm/commit/5ae5547150b3b097f8027e64770abaf1a5ef761c) | 371 | +1.1 % / +0.0 % | +3.5 % / +0.9 % | 346 | [run](https://github.com/orklah/psalm/actions/runs/46204890056) |

## Plus fortes hausses de mémoire

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13539](https://github.com/vimeo/psalm/pull/13539) | 2026-11-25 | [7.x] Report taint flows after the resolution's fixed point: resoluti… | +0.5 % | -0.1 % | drupal +2.9 % | [1](https://github.com/orklah/psalm/actions/runs/46203573357) [2](https://github.com/orklah/psalm/actions/runs/46203973505) |
| [#15235](https://github.com/vimeo/psalm/pull/15235) | 2026-11-29 | Read more PHPDoc forms (constant masks with *, self:: and static:: in… | +0.0 % | +0.8 % | php-parser +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46213814152) |
| [#14170](https://github.com/vimeo/psalm/pull/14170) | 2026-11-20 | Trust the server a request reaches when the URL's host matches a list… | +0.0 % | -0.1 % | monolog +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46221678587) |
| [#15315](https://github.com/vimeo/psalm/pull/15315) | 2026-11-29 | fix(extensions): defined() of a class constant guards the extension o… | +0.0 % | +0.4 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46213345011) |
| [#15331](https://github.com/vimeo/psalm/pull/15331) | 2026-11-28 | Forget the detached mark of a reference when it is rebound or released | +0.0 % | +0.1 % | php-parser +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46198278309) |
| [#13211](https://github.com/vimeo/psalm/pull/13211) | 2026-11-07 | fix(inheritance): compare constructors that override an abstract cons… | +0.0 % | +0.0 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46223188992) |
| [#13404](https://github.com/vimeo/psalm/pull/13404) | 2026-11-09 | fix(config): an issue named twice in the issueHandlers keeps what bot… | +0.0 % | +0.4 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46222834414) |
| [#15365](https://github.com/vimeo/psalm/pull/15365) | 2026-11-28 | perf(loops): a property not in scope at the start of a pass doesn't t… | +0.0 % | -1.0 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46197854543) |
| [#14642](https://github.com/vimeo/psalm/pull/14642) | 2026-11-24 | fix(arrays): a write under an unknown key or an append keeps the shape | +0.0 % | +0.2 % | monolog +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46202630596) [2](https://github.com/orklah/psalm/actions/runs/46203054473) |
| [#15321](https://github.com/vimeo/psalm/pull/15321) | 2026-11-29 | fix(constants): a circular class constant as a template default no lo… | +0.0 % | +0.5 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46212947245) |
| [#13719](https://github.com/vimeo/psalm/pull/13719) | 2026-11-14 | Fix crash when Psalm is used as a library without a check method (nul… | +0.0 % | +0.3 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46222069686) |
| [#13762](https://github.com/vimeo/psalm/pull/13762) | 2026-11-14 | A possibly undefined variable reads and reconciles as null when undef… | +0.0 % | -0.2 % | php-parser +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46219900027) |
| [#12686](https://github.com/vimeo/psalm/pull/12686) | 2026-11-15 | fix(foreach): a mixed value iterated by foreach may still be empty af… | +0.0 % | +0.4 % | wordpress +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46224785017) |
| [#14824](https://github.com/vimeo/psalm/pull/14824) | 2026-11-24 | Report MixedArrayAccess when a non-empty offset check is stored in a … | +0.0 % | +0.5 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46222439503) |
| [#14378](https://github.com/vimeo/psalm/pull/14378) | 2026-11-20 | Fix master self-analysis: mark cache-directory env vars as operator-c… | +0.0 % | -0.1 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46223584701) |

## Plus fortes baisses de mémoire

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13536](https://github.com/vimeo/psalm/pull/13536) | 2026-11-13 | [7.x] Keep taint graph nodes as compact rows: worker results ~600 MB … | -4.2 % | +4.2 % | webmozarts-assert +1.2 % | [1](https://github.com/orklah/psalm/actions/runs/46199173542) [2](https://github.com/orklah/psalm/actions/runs/46199587894) [3](https://github.com/orklah/psalm/actions/runs/46217627295) |
| [#12547](https://github.com/vimeo/psalm/pull/12547) | 2026-11-13 | Fix: method with an unknown parameter class is analysed when its file… | -0.0 % | +0.5 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46216517854) |
| [#15327](https://github.com/vimeo/psalm/pull/15327) | 2026-11-28 | Only look for isset-guarded properties when the constructor returns e… | -0.0 % | -0.2 % | tempest +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46198778455) |
| [#15367](https://github.com/vimeo/psalm/pull/15367) | 2026-11-28 | Don't narrow the receiver of a method call when an argument writes it… | -0.0 % | +0.2 % | wordpress +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46214226689) [2](https://github.com/orklah/psalm/actions/runs/46218303172) |
| [`29080c16b7`](https://github.com/vimeo/psalm/commit/29080c16b766f4864177a4632501e83f74648205) | 2026-11-28 | Update the files composer build generates | -0.0 % | -0.1 % | drupal +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46197340235) |
| [#14417](https://github.com/vimeo/psalm/pull/14417) | 2026-11-21 | Report only the ternary's own negated condition as redundant | -0.0 % | -0.2 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46226612951) |
| [#13286](https://github.com/vimeo/psalm/pull/13286) | 2026-11-14 | fix(isset): isset() on a typed property of a class without a construc… | -0.0 % | -0.7 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46217942889) |
| [`1b108d28a5`](https://github.com/vimeo/psalm/commit/1b108d28a5a9259de8ca916ae3a533124980dc10) | 2026-11-24 | Update the files composer build generates | -0.0 % | +0.3 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46216055004) [2](https://github.com/orklah/psalm/actions/runs/46227269821) |
| [#13793](https://github.com/vimeo/psalm/pull/13793) | 2026-11-15 | Keep getter results after calls to methods whose body writes nothing | -0.0 % | +0.4 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46220325545) |
| [#14485](https://github.com/vimeo/psalm/pull/14485) | 2026-11-21 | Report an override that widens or drops the native type of a class co… | +0.0 % | +0.1 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46201605495) [2](https://github.com/orklah/psalm/actions/runs/46202108952) |
| [#13199](https://github.com/vimeo/psalm/pull/13199) | 2026-11-20 | fix(algebra): the right side of && assigning an offset or property fo… | +0.0 % | -0.1 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46225563492) |
| [#12830](https://github.com/vimeo/psalm/pull/12830) | 2026-11-15 | fix(assertions): a nullsafe fetch identical to a non-null variable as… | +0.0 % | -0.2 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46200792266) [2](https://github.com/orklah/psalm/actions/runs/46201209515) |
| [#13627](https://github.com/vimeo/psalm/pull/13627) | 2026-11-13 | fix(control-flow): preserve outer loop exits across switch cases #136… | +0.0 % | -0.0 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46199997568) [2](https://github.com/orklah/psalm/actions/runs/46200372502) [3](https://github.com/orklah/psalm/actions/runs/46214749785) |
| [#12916](https://github.com/vimeo/psalm/pull/12916) | 2026-11-11 | fix(try): the variables of every catch count when the try always exits | +0.0 % | +0.4 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46221300316) |
| [#13279](https://github.com/vimeo/psalm/pull/13279) | 2026-11-11 | fix(docblocks): analyse the docblock of a use statement #6065 | +0.0 % | +0.2 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46225206279) |

## Plus fortes hausses de temps

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13536](https://github.com/vimeo/psalm/pull/13536) | 2026-11-13 | [7.x] Keep taint graph nodes as compact rows: worker results ~600 MB … | -4.2 % | +4.2 % | webmozarts-assert +1.2 % | [1](https://github.com/orklah/psalm/actions/runs/46199173542) [2](https://github.com/orklah/psalm/actions/runs/46199587894) [3](https://github.com/orklah/psalm/actions/runs/46217627295) |
| [#15235](https://github.com/vimeo/psalm/pull/15235) | 2026-11-29 | Read more PHPDoc forms (constant masks with *, self:: and static:: in… | +0.0 % | +0.8 % | php-parser +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46213814152) |
| [#14824](https://github.com/vimeo/psalm/pull/14824) | 2026-11-24 | Report MixedArrayAccess when a non-empty offset check is stored in a … | +0.0 % | +0.5 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46222439503) |
| [#15321](https://github.com/vimeo/psalm/pull/15321) | 2026-11-29 | fix(constants): a circular class constant as a template default no lo… | +0.0 % | +0.5 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46212947245) |
| [#12547](https://github.com/vimeo/psalm/pull/12547) | 2026-11-13 | Fix: method with an unknown parameter class is analysed when its file… | -0.0 % | +0.5 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46216517854) |
| [#15315](https://github.com/vimeo/psalm/pull/15315) | 2026-11-29 | fix(extensions): defined() of a class constant guards the extension o… | +0.0 % | +0.4 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46213345011) |
| [#13793](https://github.com/vimeo/psalm/pull/13793) | 2026-11-15 | Keep getter results after calls to methods whose body writes nothing | -0.0 % | +0.4 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46220325545) |
| [#13404](https://github.com/vimeo/psalm/pull/13404) | 2026-11-09 | fix(config): an issue named twice in the issueHandlers keeps what bot… | +0.0 % | +0.4 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46222834414) |
| [#12916](https://github.com/vimeo/psalm/pull/12916) | 2026-11-11 | fix(try): the variables of every catch count when the try always exits | +0.0 % | +0.4 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46221300316) |
| [#12686](https://github.com/vimeo/psalm/pull/12686) | 2026-11-15 | fix(foreach): a mixed value iterated by foreach may still be empty af… | +0.0 % | +0.4 % | wordpress +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46224785017) |
| [#12932](https://github.com/vimeo/psalm/pull/12932) | 2026-11-08 | fix(scanner): suppress MissingClassConstType on the class | +0.0 % | +0.3 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46217229672) |
| [#13719](https://github.com/vimeo/psalm/pull/13719) | 2026-11-14 | Fix crash when Psalm is used as a library without a check method (nul… | +0.0 % | +0.3 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46222069686) |
| [`1b108d28a5`](https://github.com/vimeo/psalm/commit/1b108d28a5a9259de8ca916ae3a533124980dc10) | 2026-11-24 | Update the files composer build generates | -0.0 % | +0.3 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46216055004) [2](https://github.com/orklah/psalm/actions/runs/46227269821) |
| [#13092](https://github.com/vimeo/psalm/pull/13092) | 2026-11-11 | fix(unused): don't report a @phpstan-var as an unnecessary @var annot… | +0.0 % | +0.3 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46226989711) |
| [#14642](https://github.com/vimeo/psalm/pull/14642) | 2026-11-24 | fix(arrays): a write under an unknown key or an append keeps the shape | +0.0 % | +0.2 % | monolog +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46202630596) [2](https://github.com/orklah/psalm/actions/runs/46203054473) |

## Dernières mesures

| Date (UTC) | Type | Base → head | Mémoire | Temps | Verdict | Run |
|---|---|---|---|---|---|---|
| 2026-11-29 05:07:43 | control (repeat a measured step) | [`3b0dfbe136`](https://github.com/vimeo/psalm/commit/3b0dfbe136a9ab53fd083c7408d08506ed15925a) → [`1b108d28a5`](https://github.com/vimeo/psalm/commit/1b108d28a5a9259de8ca916ae3a533124980dc10) | +0.0 % | +0.5 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46227269821) |
| 2026-11-29 05:00:53 | step (inside an unexplained span) | [`c1221dedab`](https://github.com/vimeo/psalm/commit/c1221dedabb18168825fd6058d26688b4d2a0afa) → [`46be4aaf25`](https://github.com/vimeo/psalm/commit/46be4aaf25e702a3cbd5ee441862911d499538c7) | +0.0 % | +0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46226989711) |
| 2026-11-29 04:56:55 | step (random unmeasured step) | [`1552477079`](https://github.com/vimeo/psalm/commit/1552477079626714b2b4bde810c38f2112991c89) → [`908f6e1100`](https://github.com/vimeo/psalm/commit/908f6e110039a75f91bd3f8b0219f8f2cc567727) | -0.0 % | -0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46226612951) |
| 2026-11-29 04:51:28 | step (inside an unexplained span) | [`b3dc12fe6c`](https://github.com/vimeo/psalm/commit/b3dc12fe6cf1f93a2ed82accfa61a918992110e0) → [`abd45b733b`](https://github.com/vimeo/psalm/commit/abd45b733b1d20137838894899c21c798d4bb23c) | +0.0 % | +0.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46226323699) |
| 2026-11-29 04:47:22 | span (32 steps) | [`4469b8569d`](https://github.com/vimeo/psalm/commit/4469b8569d7ecf713b034da6bc71583e7781fa6e) → [`fdaf68d911`](https://github.com/vimeo/psalm/commit/fdaf68d91103c5e1c9203c36bd6536bac6acdce7) | +0.1 % | +0.5 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46225949565) |
| 2026-11-29 04:42:05 | step (inside an unexplained span) | [`49a2803e63`](https://github.com/vimeo/psalm/commit/49a2803e63a8c6efb486d10663188147869e2e77) → [`9fb5a4b08b`](https://github.com/vimeo/psalm/commit/9fb5a4b08b3c062117b6f9b62a59b5893bed4e6a) | +0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46225563492) |
| 2026-11-29 04:36:38 | step (inside an unexplained span) | [`a54a1ebfe0`](https://github.com/vimeo/psalm/commit/a54a1ebfe095ce2ec49225c89fb568b8814aa552) → [`510391d981`](https://github.com/vimeo/psalm/commit/510391d98146eddd72eaeb79bb2dc837880d5c20) | +0.0 % | +0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46225206279) |
| 2026-11-29 04:31:47 | step (inside an unexplained span) | [`015337b9eb`](https://github.com/vimeo/psalm/commit/015337b9eb673b08c27bafd30a1151d9f3b9ea67) → [`539e86f397`](https://github.com/vimeo/psalm/commit/539e86f397002e9ca26e3ec3c6f94cd04be249b4) | +0.0 % | +0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46224785017) |
| 2026-11-29 04:26:09 | span (8 steps) | [`b5ea40db59`](https://github.com/vimeo/psalm/commit/b5ea40db593f3acc7a4a20cc1a9bd338ce3bd405) → [`50b544001a`](https://github.com/vimeo/psalm/commit/50b544001a08bf4ccc52abfb75b92d8761932be5) | +0.0 % | -0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46224410703) |
| 2026-11-29 04:20:58 | step (inside an unexplained span) | [`c8241f098e`](https://github.com/vimeo/psalm/commit/c8241f098e798b430e89a564abab2daadf39dc90) → [`2b7fdf617e`](https://github.com/vimeo/psalm/commit/2b7fdf617eb1cfdf5061100dab42145c5d1eaae6) | +0.0 % | -0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46224052446) |
| 2026-11-29 04:16:09 | step (inside an unexplained span) | [`664cfce3e4`](https://github.com/vimeo/psalm/commit/664cfce3e46991c62f2dcfc0cd28310cec8429b8) → [`78d192bcc4`](https://github.com/vimeo/psalm/commit/78d192bcc4e16d0e2a4f2ba2fe64333c591c0fe9) | +0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46223584701) |
| 2026-11-29 04:10:00 | step (random unmeasured step) | [`8bb77bcf83`](https://github.com/vimeo/psalm/commit/8bb77bcf83552fdd74ed82a4ce9f037894d59573) → [`46cf49aee9`](https://github.com/vimeo/psalm/commit/46cf49aee9a11d7bf4f441867e5a78b48bc6f015) | +0.0 % | +0.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46223188992) |
| 2026-11-29 04:04:45 | step (inside an unexplained span) | [`b1c75f7885`](https://github.com/vimeo/psalm/commit/b1c75f788554d3c3c4489315023f23aa190f0e9b) → [`78e360fd72`](https://github.com/vimeo/psalm/commit/78e360fd72c968ceae86a50e9459af6640cfc8f9) | +0.0 % | +0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46222834414) |
| 2026-11-29 04:00:07 | step (random unmeasured step) | [`c6a8b9eb23`](https://github.com/vimeo/psalm/commit/c6a8b9eb2397d7ab3aa1539a41dddcf563bf4910) → [`56df982306`](https://github.com/vimeo/psalm/commit/56df982306138c4faee63ef656a1efab08ea9472) | +0.0 % | +0.5 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46222439503) |
| 2026-11-29 03:54:28 | step (inside an unexplained span) | [`80819e6237`](https://github.com/vimeo/psalm/commit/80819e62371567d13bdce85dbe946eae3be18a86) → [`110ad2a635`](https://github.com/vimeo/psalm/commit/110ad2a6353c8d5f67d05e9f4fb32c02a39685b7) | +0.0 % | +0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46222069686) |
| 2026-11-29 03:49:17 | step (random unmeasured step) | [`0995fb45f5`](https://github.com/vimeo/psalm/commit/0995fb45f5921b238782fc3d41bfa92f043641bc) → [`8cf2ad2ffb`](https://github.com/vimeo/psalm/commit/8cf2ad2ffbbc6d9f2e16e456777ecd6eb8f3a3dc) | +0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46221678587) |
| 2026-11-29 03:43:53 | step (random unmeasured step) | [`2464bb9750`](https://github.com/vimeo/psalm/commit/2464bb9750450eed1b7f1156578c2d1afd6a9d6d) → [`940e8b6c10`](https://github.com/vimeo/psalm/commit/940e8b6c105ad5083b556eefa28e1eee170bf732) | +0.0 % | +0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46221300316) |
| 2026-11-29 03:38:39 | step (inside an unexplained span) | [`03bcb23dd3`](https://github.com/vimeo/psalm/commit/03bcb23dd3e25ec8469f5446516a8aeed0f5a417) → [`34f4707494`](https://github.com/vimeo/psalm/commit/34f4707494eb0007b7c3f4f1ce4c885f18ad52a6) | +0.0 % | +0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46220996869) |
| 2026-11-29 03:34:36 | span (32 steps) | [`f9c2a56b71`](https://github.com/vimeo/psalm/commit/f9c2a56b71efcadd0c05658f6fb5b38bf9b0ee29) → [`306b998fcd`](https://github.com/vimeo/psalm/commit/306b998fcd46b5ac90d9edb3b000f698ff0b631b) | -0.0 % | +0.6 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46220662124) |
| 2026-11-29 03:30:21 | step (inside an unexplained span) | [`c5b9236013`](https://github.com/vimeo/psalm/commit/c5b92360136afdde9ae54e054a146df9eaac4d21) → [`3c6e279f2c`](https://github.com/vimeo/psalm/commit/3c6e279f2cdb841fd8ade4a29c6c73e667173623) | -0.0 % | +0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46220325545) |

<!-- generated:end -->
