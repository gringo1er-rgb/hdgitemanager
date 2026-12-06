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
        <p class="mb-1"><strong>Statut séjour :</strong>
          {if $hdg_res.status == 'confirmed'}
            <span class="badge badge-success label label-success">{$hdg_status_label|escape:'html':'UTF-8'}</span>
          {elseif $hdg_res.status == 'pending'}
            <span class="badge badge-warning label label-warning" style="background:#fff3cd;color:#7a5200;border:1px solid #e6be4c;">{$hdg_status_label|escape:'html':'UTF-8'}</span>
          {elseif $hdg_res.status == 'hold'}
            <span class="badge badge-info label label-info">{$hdg_status_label|escape:'html':'UTF-8'}</span>
          {else}
            <span class="badge badge-secondary label label-default">{$hdg_status_label|escape:'html':'UTF-8'}</span>
          {/if}
        </p>
        {if $hdg_res.status == 'pending' && $hdg_expires_fr}
          <p class="mb-1"><small class="text-muted">Libération automatique prévue le : <strong>{$hdg_expires_fr|escape:'html':'UTF-8'}</strong></small></p>
        {/if}
        {if isset($hdg_res.reminder_count) && $hdg_res.reminder_count > 0}
          <p class="mb-0"><small class="text-info">{$hdg_res.reminder_count|intval} e-mail(s) de relance envoyé(s){if $hdg_last_reminder_fr} (dernier : {$hdg_last_reminder_fr|escape:'html':'UTF-8'}){/if}</small></p>
        {/if}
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
        <p class="mb-1"><strong>Total séjour :</strong> {$hdg_res.total_price|number_format:2:',':' '} €</p>
        {if isset($hdg_res.deposit_amount) && $hdg_res.deposit_amount > 0}
          <p class="mb-0" style="padding-top:6px;border-top:1px dashed #dde3de;">
            <strong>Caution (hors commande) :</strong> {$hdg_res.deposit_amount|number_format:2:',':' '} €
            <span class="badge badge-info label label-info">{$hdg_deposit_status_label|escape:'html':'UTF-8'}</span>
            <br><small class="text-muted">{$hdg_deposit_mode_label|escape:'html':'UTF-8'}{if !empty($hdg_res.deposit_reference)} · Réf. {$hdg_res.deposit_reference|escape:'html':'UTF-8'}{/if}</small>
            {if $hdg_res.deposit_status == 'retained' && $hdg_res.deposit_retained_amount > 0}
              <br><small class="text-danger"><strong>Retenue : {$hdg_res.deposit_retained_amount|number_format:2:',':' '} €</strong>{if !empty($hdg_res.deposit_notes)} — {$hdg_res.deposit_notes|escape:'html':'UTF-8'}{/if}</small>
            {/if}
          </p>
        {/if}
      </div>
    </div>
  </div>
</div>
