// Un bouton marqué data-copier="id" copie la valeur du champ id (lien d'agenda du profil, US-206).
document.addEventListener('click', (e) => {
    const bouton = e.target instanceof Element ? e.target.closest('[data-copier]') : null;
    const champ = bouton ? document.getElementById(bouton.getAttribute('data-copier') ?? '') : null;
    if (!(champ instanceof HTMLInputElement)) {
        return;
    }
    champ.select();
    navigator.clipboard?.writeText(champ.value).then(() => {
        bouton.textContent = 'Copié';
    }, () => {});
});
