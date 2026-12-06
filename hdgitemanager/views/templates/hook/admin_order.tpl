{* Détail de la réservation affiché sur la fiche commande du Back-Office (PS 1.7 à 9.x) *}
<div class="card panel mt-2">
  <div class="card-header panel-heading">
    <h3 class="card-header-title">
      HD Gîte Manager — {$hdg_res.lodging_name|escape:'html':'UTF-8'} (Réservation #{$hdg_res.id_reservation|intval})
    </h3>
  </div>
  <div class="card-body">
    <div class="row">
      <div class="col-md-6">
        <p class="mb-1"><strong>Hébergement :</strong> {$hdg_res.lodging_name|escape:'html':'UTF-8'}</p>
        <p class="mb-1"><strong>Arrivée :</strong> {$hdg_checkin_fr|escape:'html':'UTF-8'}</p>
        <p class="mb-1"><strong>Départ :</strong> {$hdg_checkout_fr|escape:'html':'UTF-8'}</p>
        <p class="mb-1"><strong>Durée :</strong> {$hdg_res.nights|intval} nuit(s)</p>
        <p class="mb-1"><strong>Voyageurs :</strong> {$hdg_res.adults|intval} adulte(s), {$hdg_res.children|intval} enfant(s)</p>
        <p class="mb-0"><strong>Statut séjour :</strong> <span class="badge badge-success">{$hdg_res.status|escape:'html':'UTF-8'}</span></p>
      </div>
      <div class="col-md-6">
        <p class="mb-1"><strong>Nuitées :</strong> {$hdg_res.nights_total|number_format:2:',':' '} €</p>
        <p class="mb-1"><strong>Frais de ménage :</strong> {$hdg_res.cleaning_fee|number_format:2:',':' '} €</p>
        <p class="mb-1"><strong>Taxe de séjour :</strong> {$hdg_res.tourist_tax|number_format:2:',':' '} €</p>
        {if $hdg_res.extras|@count > 0}
          <p class="mb-1"><strong>Options :</strong></p>
          <ul class="mb-1">
            {foreach from=$hdg_res.extras item=ex}
              <li>{$ex.name|escape:'html':'UTF-8'} : {$ex.total|number_format:2:',':' '} €</li>
            {/foreach}
          </ul>
        {/if}
        <p class="mb-0"><strong>Total séjour :</strong> {$hdg_res.total_price|number_format:2:',':' '} €</p>
      </div>
    </div>
  </div>
</div>
