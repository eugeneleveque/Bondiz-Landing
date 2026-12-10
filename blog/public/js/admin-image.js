/*
 * Admin des articles : transforme le champ « Image » en zone de dépôt.
 *
 * Le vrai <input type="file"> recouvre toute la zone, invisible : un clic
 * ouvre le sélecteur de fichiers et un fichier glissé dessus est reçu par le
 * navigateur lui-même. Ce script ne fait qu'afficher l'aperçu, le nom du
 * fichier et les erreurs évidentes (format, taille) avant l'envoi.
 */
(function () {
    'use strict';

    var FORMATS = ['image/jpeg', 'image/png', 'image/webp'];
    var TAILLE_MAX = 5 * 1024 * 1024;

    function taille(octets) {
        return (octets / 1024 / 1024).toFixed(1).replace('.', ',') + ' Mo';
    }

    function preparer(input) {
        if (input.dataset.zoneDepot) {
            return;
        }
        input.dataset.zoneDepot = '1';

        var zone = document.createElement('div');
        zone.className = 'bz-zone-depot';
        zone.innerHTML =
            '<img class="bz-zone-depot__apercu" alt="" hidden>' +
            '<p class="bz-zone-depot__texte"><strong>Glissez une image ici</strong><br>ou cliquez pour en choisir une</p>' +
            '<p class="bz-zone-depot__fichier" hidden></p>' +
            '<p class="bz-zone-depot__erreur" role="alert" hidden></p>';

        input.parentNode.insertBefore(zone, input);
        zone.appendChild(input);
        input.classList.add('bz-zone-depot__champ');

        var apercu = zone.querySelector('.bz-zone-depot__apercu');
        var texte = zone.querySelector('.bz-zone-depot__texte');
        var fichier = zone.querySelector('.bz-zone-depot__fichier');
        var erreur = zone.querySelector('.bz-zone-depot__erreur');

        function afficher() {
            var choisi = input.files && input.files[0];
            erreur.hidden = true;
            zone.classList.remove('bz-zone-depot--erreur');

            if (!choisi) {
                apercu.hidden = true;
                fichier.hidden = true;
                texte.hidden = false;
                return;
            }

            var probleme = null;
            if (FORMATS.indexOf(choisi.type) === -1) {
                probleme = 'Formats acceptés : JPEG, PNG ou WebP.';
            } else if (choisi.size > TAILLE_MAX) {
                probleme = 'L’image fait ' + taille(choisi.size) + ' : 5 Mo maximum.';
            }
            if (probleme) {
                erreur.textContent = probleme;
                erreur.hidden = false;
                zone.classList.add('bz-zone-depot--erreur');
                input.value = '';
                apercu.hidden = true;
                fichier.hidden = true;
                texte.hidden = false;
                return;
            }

            if (apercu.src) {
                URL.revokeObjectURL(apercu.src);
            }
            apercu.src = URL.createObjectURL(choisi);
            apercu.hidden = false;
            texte.hidden = true;
            fichier.textContent = choisi.name + ' (' + taille(choisi.size) + ') — cliquez ou glissez une autre image pour la remplacer';
            fichier.hidden = false;
        }

        input.addEventListener('change', afficher);

        // Survol pendant le glisser : la zone s'éclaire.
        ['dragenter', 'dragover'].forEach(function (type) {
            input.addEventListener(type, function () { zone.classList.add('bz-zone-depot--survol'); });
        });
        ['dragleave', 'drop'].forEach(function (type) {
            input.addEventListener(type, function () { zone.classList.remove('bz-zone-depot--survol'); });
        });
    }

    function tout() {
        document.querySelectorAll('.bz-depot-image input[type="file"]').forEach(preparer);
    }

    // Un fichier lâché à côté de la zone ne doit pas ouvrir l'image dans l'onglet.
    ['dragover', 'drop'].forEach(function (type) {
        window.addEventListener(type, function (event) {
            if (!event.target.closest || !event.target.closest('.bz-zone-depot')) {
                event.preventDefault();
            }
        });
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', tout);
    } else {
        tout();
    }
})();
