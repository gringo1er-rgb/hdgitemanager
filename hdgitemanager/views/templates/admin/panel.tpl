{* HD Gîte Manager — Back-Office 6-Tab Dashboard (PS 1.7.x à 9.x.x) — par Hervé D *}
<div class="hdg-admin-wrap">
  <div class="hdg-admin-header">
    <div class="hdg-admin-brand">
      <img src="{$hdg_logo_url|escape:'html':'UTF-8'}" alt="HD Gîte Manager" width="52" height="52">
      <div>
        <h2>HD Gîte Manager <small>par Hervé D</small></h2>
        <p>Gestion &amp; réservation autonome de gîtes · PrestaShop {$hdg_ps_version|escape:'html':'UTF-8'} · Mode tarifaire : {$hdg_pricing_mode|escape:'html':'UTF-8'}</p>
      </div>
    </div>
    <div class="hdg-admin-links">
      <a href="{$hdg_booking_url|escape:'html':'UTF-8'}" target="_blank" rel="noopener" class="btn btn-default">Page de réservation ↗</a>
      <a href="{$hdg_front_url|escape:'html':'UTF-8'}" target="_blank" rel="noopener" class="btn btn-primary">Voir le site ↗</a>
    </div>
  </div>

  {foreach from=$hdg_messages item=msg}
    <div class="alert alert-success">{$msg|escape:'html':'UTF-8'}</div>
  {/foreach}
  {foreach from=$hdg_errors item=err}
    <div class="alert alert-danger">{$err|escape:'html':'UTF-8'}</div>
  {/foreach}

  {* ONGLETS *}
  <ul class="hdg-admin-tabs">
    <li class="{if $hdg_active_tab == 'calendar'}active{/if}">
      <a href="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=calendar&hdg_month={$hdg_month_param|escape:'url'}&hdg_lodging={$hdg_filter_lodging|intval}">Calendrier &amp; Réservations</a>
    </li>
    <li class="{if $hdg_active_tab == 'lodgings'}active{/if}">
      <a href="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=lodgings">Mes Gîtes ({$hdg_lodgings|@count})</a>
    </li>
    <li class="{if $hdg_active_tab == 'seasons'}active{/if}">
      <a href="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=seasons">Saisons ({$hdg_seasons|@count})</a>
    </li>
    <li class="{if $hdg_active_tab == 'extras'}active{/if}">
      <a href="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=extras">Options ({$hdg_extras|@count})</a>
    </li>
    <li class="{if $hdg_active_tab == 'settings'}active{/if}">
      <a href="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=settings">Réglages généraux</a>
    </li>
    <li class="{if $hdg_active_tab == 'mobile'}active{/if}">
      <a href="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=mobile">Application mobile (QR)</a>
    </li>
    <li class="{if $hdg_active_tab == 'guide'}active{/if}">
      <a href="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=guide">Guide des options</a>
    </li>
  </ul>

  {* ==================== TAB 1 : CALENDRIER & RÉSERVATIONS ==================== *}
  {if $hdg_active_tab == 'calendar'}
    <div class="row">
      <div class="col-lg-7">
        <div class="panel hdg-card">
          {if $hdg_lodgings|@count > 1}
            <div class="hdg-lodging-bar">
              <span>Planning affiché :</span>
              {foreach from=$hdg_lodgings item=l}
                <a class="btn btn-xs {if $l.id_lodging == $hdg_filter_lodging}btn-primary{else}btn-default{/if}"
                   href="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=calendar&hdg_month={$hdg_month_param|escape:'url'}&hdg_lodging={$l.id_lodging|intval}">
                  {$l.name|escape:'html':'UTF-8'}
                </a>
              {/foreach}
            </div>
          {/if}

          <div class="hdg-cal-head">
            <a class="btn btn-default btn-sm" href="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=calendar&hdg_month={$hdg_prev_month|escape:'url'}&hdg_lodging={$hdg_filter_lodging|intval}">← Précédent</a>
            <h3>{$hdg_cal.title|escape:'html':'UTF-8'}</h3>
            <a class="btn btn-default btn-sm" href="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=calendar&hdg_month={$hdg_next_month|escape:'url'}&hdg_lodging={$hdg_filter_lodging|intval}">Suivant →</a>
          </div>

          <table class="hdg-admin-cal">
            <thead>
              <tr><th>Lun</th><th>Mar</th><th>Mer</th><th>Jeu</th><th>Ven</th><th>Sam</th><th>Dim</th></tr>
            </thead>
            <tbody>
              {foreach from=$hdg_cal.weeks item=week}
                <tr>
                  {foreach from=$week item=cell}
                    {if $cell === null}
                      <td class="empty"></td>
                    {else}
                      <td class="status-{$cell.status|escape:'html':'UTF-8'} {if $cell.is_today}is-today{/if}">
                        <span class="day-num">{$cell.day|intval}</span>
                        {if $cell.label}
                          <span class="day-label" title="{$cell.label|escape:'html':'UTF-8'}">{$cell.label|truncate:14:'…'|escape:'html':'UTF-8'}</span>
                        {/if}
                      </td>
                    {/if}
                  {/foreach}
                </tr>
              {/foreach}
            </tbody>
          </table>
          <div class="hdg-legend">
            <span><i class="dot free"></i> Libre</span>
            <span><i class="dot confirmed"></i> Confirmée</span>
            <span><i class="dot pending"></i> En attente de confirmation</span>
            <span><i class="dot blocked"></i> Bloqué</span>
            <span><i class="dot hold"></i> Paiement en cours</span>
          </div>
        </div>

        <div class="panel hdg-card">
          <h3>Flux iCal privés (Google Calendar, Apple Calendar, Outlook)</h3>
          <div class="form-group">
            <label>Flux iCal du gîte affiché</label>
            <input type="text" class="form-control" readonly value="{$hdg_ical_lodging_url|escape:'html':'UTF-8'}" onclick="this.select()">
          </div>
          {if $hdg_lodgings|@count > 1}
            <div class="form-group">
              <label>Flux iCal global (tous les gîtes réunis)</label>
              <input type="text" class="form-control" readonly value="{$hdg_ical_global_url|escape:'html':'UTF-8'}" onclick="this.select()">
            </div>
          {/if}
        </div>
      </div>

      <div class="col-lg-5">
        <div class="panel hdg-card">
          <h3>Bloquer des dates / Saisir une réservation</h3>
          <form method="post" action="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=calendar&hdg_month={$hdg_month_param|escape:'url'}&hdg_lodging={$hdg_filter_lodging|intval}">
            <input type="hidden" name="hdg_action" value="add_manual_booking">
            <div class="form-group">
              <label>Gîte concerné</label>
              <select name="manual_lodging" class="form-control">
                {foreach from=$hdg_lodgings item=l}
                  <option value="{$l.id_lodging|intval}" {if $l.id_lodging == $hdg_filter_lodging}selected{/if}>{$l.name|escape:'html':'UTF-8'}</option>
                {/foreach}
              </select>
            </div>
            <div class="form-group">
              <label>Type d’entrée</label>
              <select name="manual_status" class="form-control">
                <option value="blocked">Blocage manuel (travaux, usage perso, fermé)</option>
                <option value="confirmed">Réservation confirmée (téléphone / direct)</option>
                <option value="pending">En attente de confirmation (paiement à recevoir)</option>
              </select>
            </div>
            <div class="row">
              <div class="col-sm-6 form-group">
                <label>Arrivée</label>
                <input type="date" name="manual_check_in" class="form-control" required>
              </div>
              <div class="col-sm-6 form-group">
                <label>Départ</label>
                <input type="date" name="manual_check_out" class="form-control" required>
              </div>
            </div>
            <div class="form-group">
              <label>Voyageur / Motif</label>
              <input type="text" name="manual_guest_name" class="form-control" placeholder="Ex. Famille Martin ou Entretien">
            </div>
            <div class="row">
              <div class="col-sm-6 form-group">
                <label>E-mail</label>
                <input type="email" name="manual_guest_email" class="form-control">
              </div>
              <div class="col-sm-6 form-group">
                <label>Téléphone</label>
                <input type="text" name="manual_guest_phone" class="form-control">
              </div>
            </div>
            <div class="row">
              <div class="col-sm-6 form-group">
                <label>Adultes</label>
                <input type="number" name="manual_adults" class="form-control" min="1" value="2">
              </div>
              <div class="col-sm-6 form-group">
                <label>Enfants</label>
                <input type="number" name="manual_children" class="form-control" min="0" value="0">
              </div>
            </div>
            <div class="form-group">
              <label>Notes internes</label>
              <textarea name="manual_notes" class="form-control" rows="2"></textarea>
            </div>
            <button type="submit" class="btn btn-primary">Enregistrer</button>
          </form>
        </div>
      </div>
    </div>

    <div class="panel hdg-card">
      <h3>Toutes les réservations &amp; blocages</h3>
      {if $hdg_reservations|@count == 0}
        <p class="text-muted">Aucune réservation enregistrée pour le moment.</p>
      {else}
        <div class="table-responsive">
          <table class="table table-striped">
            <thead>
              <tr><th>#</th><th>Gîte</th><th>Statut</th><th>Dates</th><th>Nuits</th><th>Voyageur / Motif</th><th>Pers.</th><th>Total</th><th>Caution</th><th>Cmd</th><th>Actions</th></tr>
            </thead>
            <tbody>
              {foreach from=$hdg_reservations item=r}
                <tr>
                  <td>{$r.id_reservation|intval}</td>
                  <td><strong>{$r.lodging_name|escape:'html':'UTF-8'}</strong></td>
                  <td>
                    {if $r.status == 'confirmed'}
                      <span class="label label-success badge badge-success">Confirmée</span>
                    {elseif $r.status == 'pending'}
                      <span class="label badge hdg-badge-pending">En attente de confirmation</span>
                      {if $r.hold_expires_fr}
                        <br><small class="text-muted">Libération auto : {$r.hold_expires_fr|escape:'html':'UTF-8'}</small>
                      {else}
                        <br><small class="text-muted">Sans libération auto</small>
                      {/if}
                      {if $r.reminder_count > 0}
                        <br><small class="text-info">{$r.reminder_count|intval} relance(s){if $r.last_reminder_fr} · {$r.last_reminder_fr|escape:'html':'UTF-8'}{/if}</small>
                      {/if}
                    {elseif $r.status == 'blocked'}
                      <span class="label label-warning badge badge-warning">Bloqué</span>
                    {elseif $r.status == 'hold'}
                      <span class="label label-info badge badge-info">Paiement en cours</span>
                    {else}
                      <span class="label label-default badge badge-secondary">Annulée</span>
                    {/if}
                  </td>
                  <td>{$r.check_in_fr|escape:'html':'UTF-8'} → {$r.check_out_fr|escape:'html':'UTF-8'}</td>
                  <td>{$r.nights|intval}</td>
                  <td>{$r.guest_name|escape:'html':'UTF-8'}{if $r.guest_email}<br><small class="text-muted">{$r.guest_email|escape:'html':'UTF-8'}</small>{/if}{if $r.notes}<br><small class="text-muted">{$r.notes|escape:'html':'UTF-8'}</small>{/if}</td>
                  <td>{$r.adults|intval} ad.{if $r.children > 0}, {$r.children|intval} enf.{/if}</td>
                  <td>{if $r.total_price > 0}<strong>{$r.total_price|number_format:2:',':' '} €</strong>{else}—{/if}</td>
                  <td>
                    {if $r.deposit_amount > 0 && $r.deposit_status != 'none'}
                      <strong>{$r.deposit_amount|number_format:2:',':' '} €</strong>
                      <span class="label badge hdg-dep-{$r.deposit_status|escape:'html':'UTF-8'}">{$r.deposit_status_label|escape:'html':'UTF-8'}</span>
                      {if !empty($r.deposit_reference)}
                        <br><small class="text-muted">Réf. {$r.deposit_reference|escape:'html':'UTF-8'}</small>
                      {/if}
                      {if $r.deposit_status == 'pending' && $r.deposit_requested_fr}
                        <br><small class="text-info">Demandée le {$r.deposit_requested_fr|escape:'html':'UTF-8'}</small>
                      {/if}
                      {if $r.deposit_status == 'returned' && $r.deposit_updated_fr}
                        <br><small class="text-muted">Le {$r.deposit_updated_fr|escape:'html':'UTF-8'}</small>
                      {/if}
                      {if $r.deposit_status == 'retained'}
                        <br><small class="text-danger"><strong>Retenu : {$r.deposit_retained_amount|number_format:2:',':' '} €</strong>{if !empty($r.deposit_notes)} — {$r.deposit_notes|escape:'html':'UTF-8'}{/if}</small>
                      {/if}
                      {if $r.status != 'cancelled' && $r.status != 'blocked'}
                        <div class="hdg-dep-actions">
                          {if $r.deposit_status == 'pending'}
                            <form method="post" action="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=calendar&hdg_month={$hdg_month_param|escape:'url'}&hdg_lodging={$hdg_filter_lodging|intval}" style="display:inline;">
                              <input type="hidden" name="hdg_action" value="send_deposit_request">
                              <input type="hidden" name="id_reservation" value="{$r.id_reservation|intval}">
                              <button type="submit" class="btn btn-default btn-xs" onclick="return confirm('Envoyer la demande de caution par e-mail au voyageur ?')">Demander</button>
                            </form>
                            <form method="post" action="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=calendar&hdg_month={$hdg_month_param|escape:'url'}&hdg_lodging={$hdg_filter_lodging|intval}" style="display:inline;" onsubmit="return hdgPromptDepositReceived(this);">
                              <input type="hidden" name="hdg_action" value="mark_deposit_received">
                              <input type="hidden" name="id_reservation" value="{$r.id_reservation|intval}">
                              <input type="hidden" name="deposit_reference" value="">
                              <button type="submit" class="btn btn-primary btn-xs">Reçue</button>
                            </form>
                          {elseif $r.deposit_status == 'received'}
                            <form method="post" action="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=calendar&hdg_month={$hdg_month_param|escape:'url'}&hdg_lodging={$hdg_filter_lodging|intval}" style="display:inline;">
                              <input type="hidden" name="hdg_action" value="mark_deposit_returned">
                              <input type="hidden" name="id_reservation" value="{$r.id_reservation|intval}">
                              <button type="submit" class="btn btn-success btn-xs" onclick="return confirm('Confirmer la restitution intégrale de la caution (un e-mail de confirmation sera envoyé au voyageur) ?')">Restituer</button>
                            </form>
                            <form method="post" action="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=calendar&hdg_month={$hdg_month_param|escape:'url'}&hdg_lodging={$hdg_filter_lodging|intval}" style="display:inline;" onsubmit="return hdgPromptDepositRetained(this, {$r.deposit_amount|floatval});">
                              <input type="hidden" name="hdg_action" value="mark_deposit_retained">
                              <input type="hidden" name="id_reservation" value="{$r.id_reservation|intval}">
                              <input type="hidden" name="deposit_retained_amount" value="">
                              <input type="hidden" name="deposit_notes" value="">
                              <button type="submit" class="btn btn-danger btn-xs">Retenir</button>
                            </form>
                          {/if}
                        </div>
                      {/if}
                    {else}
                      <span class="text-muted">—</span>
                    {/if}
                  </td>
                  <td>{if $r.id_order}#{$r.id_order|intval}{else}Manuel{/if}</td>
                  <td class="hdg-actions-cell">
                    {if $r.status == 'pending'}
                      <form method="post" action="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=calendar&hdg_month={$hdg_month_param|escape:'url'}&hdg_lodging={$hdg_filter_lodging|intval}" style="display:inline;">
                        <input type="hidden" name="hdg_action" value="send_pending_reminder">
                        <input type="hidden" name="id_reservation" value="{$r.id_reservation|intval}">
                        <button type="submit" class="btn btn-info btn-xs" onclick="return confirm('Envoyer un e-mail de relance au voyageur pour cette réservation en attente ?')">Relancer par mail</button>
                      </form>
                      <form method="post" action="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=calendar&hdg_month={$hdg_month_param|escape:'url'}&hdg_lodging={$hdg_filter_lodging|intval}" style="display:inline;">
                        <input type="hidden" name="hdg_action" value="confirm_reservation">
                        <input type="hidden" name="id_reservation" value="{$r.id_reservation|intval}">
                        <button type="submit" class="btn btn-success btn-xs" onclick="return confirm('Confirmer définitivement cette période ?')">Confirmer</button>
                      </form>
                    {/if}
                    {if $r.status != 'cancelled'}
                      <form method="post" action="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=calendar&hdg_month={$hdg_month_param|escape:'url'}&hdg_lodging={$hdg_filter_lodging|intval}" style="display:inline;">
                        <input type="hidden" name="hdg_action" value="cancel_reservation">
                        <input type="hidden" name="id_reservation" value="{$r.id_reservation|intval}">
                        <button type="submit" class="btn btn-warning btn-xs" onclick="return confirm('Libérer ces dates ?')">Libérer</button>
                      </form>
                    {/if}
                    <form method="post" action="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=calendar&hdg_month={$hdg_month_param|escape:'url'}&hdg_lodging={$hdg_filter_lodging|intval}" style="display:inline;">
                      <input type="hidden" name="hdg_action" value="delete_reservation">
                      <input type="hidden" name="id_reservation" value="{$r.id_reservation|intval}">
                      <button type="submit" class="btn btn-danger btn-xs" onclick="return confirm('Supprimer définitivement ?')">Supprimer</button>
                    </form>
                  </td>
                </tr>
              {/foreach}
            </tbody>
          </table>
        </div>
        {literal}
        <script>
          function hdgPromptDepositReceived(form) {
            var ref = window.prompt('Référence du dépôt de caution (facultatif — ex. Chèque n°4821, Virement, Réf. Swikly) :', '');
            if (ref === null) { return false; }
            form.querySelector('input[name="deposit_reference"]').value = ref.trim();
            return true;
          }
          function hdgPromptDepositRetained(form, maxAmt) {
            var amtStr = window.prompt('Montant à retenir sur la caution (max ' + maxAmt.toFixed(2) + ' €) :', maxAmt.toFixed(2));
            if (amtStr === null) { return false; }
            var val = parseFloat(amtStr.replace(',', '.'));
            if (isNaN(val) || val <= 0) {
              alert('Montant invalide.');
              return false;
            }
            var reason = window.prompt('Motif de la retenue (ex. Casse, ménage non fait) :', '');
            if (reason === null) { return false; }
            form.querySelector('input[name="deposit_retained_amount"]').value = val.toFixed(2);
            form.querySelector('input[name="deposit_notes"]').value = reason.trim();
            return true;
          }
        </script>
        {/literal}
      {/if}
    </div>
  {/if}

  {* ==================== TAB 2 : MES GÎTES (MULTI-GÎTES) ==================== *}
  {if $hdg_active_tab == 'lodgings'}
    <div class="panel hdg-card">
      <h3>Gîtes enregistrés</h3>
      <table class="table table-striped">
        <thead>
          <tr><th>#</th><th>Nom</th><th>Localisation</th><th>Tarif / nuit</th><th>Ménage</th><th>Taxe séjour</th><th>Caution</th><th>Capacité</th><th>Statut</th><th>Actions</th></tr>
        </thead>
        <tbody>
          {foreach from=$hdg_lodgings item=l}
            <tr>
              <td>{$l.id_lodging|intval}</td>
              <td><strong>{$l.name|escape:'html':'UTF-8'}</strong></td>
              <td>{$l.location|escape:'html':'UTF-8'}</td>
              <td>{$l.base_price|number_format:2:',':' '} €{if $l.weekend_price > 0} <small>(WE {$l.weekend_price|number_format:0:',':' '} €)</small>{/if}</td>
              <td>{$l.cleaning_fee|number_format:2:',':' '} €</td>
              <td>{$l.tourist_tax|number_format:2:',':' '} €</td>
              <td>{if $l.deposit_amount > 0 && $l.deposit_mode != 'none'}<strong>{$l.deposit_amount|number_format:0:',':' '} €</strong><br><small class="text-muted">{$l.deposit_mode_label|escape:'html':'UTF-8'}</small>{else}<span class="text-muted">Aucune</span>{/if}</td>
              <td>{$l.max_guests|intval} pers.</td>
              <td>{if $l.active}<span class="label label-success badge badge-success">Actif</span>{else}<span class="label label-default badge badge-secondary">Inactif</span>{/if}</td>
              <td>
                <a class="btn btn-default btn-xs" href="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=lodgings&edit_lodging={$l.id_lodging|intval}#hdg-lodging-form">Modifier</a>
                {if $hdg_lodgings|@count > 1}
                  <form method="post" action="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=lodgings" style="display:inline;">
                    <input type="hidden" name="hdg_action" value="delete_lodging">
                    <input type="hidden" name="id_lodging" value="{$l.id_lodging|intval}">
                    <button type="submit" class="btn btn-danger btn-xs" onclick="return confirm('Supprimer ce gîte ?')">Supprimer</button>
                  </form>
                {/if}
              </td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    </div>

    <div id="hdg-lodging-form" class="panel hdg-card">
      <h3>{if $hdg_editing_lodging}Modifier le gîte : {$hdg_editing_lodging.name|escape:'html':'UTF-8'}{else}Ajouter un nouveau gîte{/if}</h3>
      <form method="post" action="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=lodgings">
        <input type="hidden" name="hdg_action" value="save_lodging">
        <input type="hidden" name="id_lodging" value="{if $hdg_editing_lodging}{$hdg_editing_lodging.id_lodging|intval}{else}0{/if}">

        <div class="row">
          <div class="col-md-5 form-group">
            <label>Nom du gîte *</label>
            <input type="text" name="lodging_name" class="form-control" value="{if $hdg_editing_lodging}{$hdg_editing_lodging.name|escape:'html':'UTF-8'}{/if}" placeholder="Ex. Gîte de la Forêt" required>
          </div>
          <div class="col-md-5 form-group">
            <label>Localisation</label>
            <input type="text" name="location" class="form-control" value="{if $hdg_editing_lodging}{$hdg_editing_lodging.location|escape:'html':'UTF-8'}{/if}" placeholder="Ex. La Neuville-en-Hez · Oise">
          </div>
          <div class="col-md-2 form-group">
            <label>Statut</label>
            <select name="active" class="form-control">
              <option value="1" {if !$hdg_editing_lodging || $hdg_editing_lodging.active}selected{/if}>Actif</option>
              <option value="0" {if $hdg_editing_lodging && !$hdg_editing_lodging.active}selected{/if}>Masqué</option>
            </select>
          </div>
        </div>

        <div class="row">
          <div class="col-md-6 form-group">
            <label>Sous-titre / Accroche</label>
            <input type="text" name="subtitle" class="form-control" value="{if $hdg_editing_lodging}{$hdg_editing_lodging.subtitle|escape:'html':'UTF-8'}{/if}">
          </div>
          <div class="col-md-6 form-group">
            <label>URL de la photo principale (Hero)</label>
            <input type="text" name="hero_image_url" class="form-control" value="{if $hdg_editing_lodging}{$hdg_editing_lodging.hero_image_url|escape:'html':'UTF-8'}{/if}" placeholder="https://votresite.fr/img/cms/gite.jpg">
          </div>
        </div>

        <div class="row">
          <div class="col-md-3 form-group">
            <label>Tarif de base (€ / nuit) *</label>
            <input type="number" step="0.01" min="1" name="base_price" class="form-control" value="{if $hdg_editing_lodging}{$hdg_editing_lodging.base_price|floatval}{else}120{/if}" required>
          </div>
          <div class="col-md-3 form-group">
            <label>Tarif week-end ven./sam. (€)</label>
            <input type="number" step="0.01" min="0" name="weekend_price" class="form-control" value="{if $hdg_editing_lodging}{$hdg_editing_lodging.weekend_price|floatval}{else}140{/if}">
          </div>
          <div class="col-md-3 form-group">
            <label>Frais de ménage (€ / séjour)</label>
            <input type="number" step="0.01" min="0" name="cleaning_fee" class="form-control" value="{if $hdg_editing_lodging}{$hdg_editing_lodging.cleaning_fee|floatval}{else}60{/if}">
          </div>
          <div class="col-md-3 form-group">
            <label>Taxe de séjour (€ / adulte / nuit)</label>
            <input type="number" step="0.01" min="0" name="tourist_tax" class="form-control" value="{if $hdg_editing_lodging}{$hdg_editing_lodging.tourist_tax|floatval}{else}1.50{/if}">
          </div>
        </div>

        <div class="row">
          <div class="col-md-2 form-group">
            <label>Nuits min.</label>
            <input type="number" min="1" name="min_nights" class="form-control" value="{if $hdg_editing_lodging}{$hdg_editing_lodging.min_nights|intval}{else}2{/if}">
          </div>
          <div class="col-md-2 form-group">
            <label>Nuits max.</label>
            <input type="number" min="1" name="max_nights" class="form-control" value="{if $hdg_editing_lodging}{$hdg_editing_lodging.max_nights|intval}{else}28{/if}">
          </div>
          <div class="col-md-2 form-group">
            <label>Capacité max</label>
            <input type="number" min="1" name="max_guests" class="form-control" value="{if $hdg_editing_lodging}{$hdg_editing_lodging.max_guests|intval}{else}6{/if}">
          </div>
          <div class="col-md-2 form-group">
            <label>Adultes max</label>
            <input type="number" min="1" name="max_adults" class="form-control" value="{if $hdg_editing_lodging}{$hdg_editing_lodging.max_adults|intval}{else}6{/if}">
          </div>
          <div class="col-md-2 form-group">
            <label>Enfants max</label>
            <input type="number" min="0" name="max_children" class="form-control" value="{if $hdg_editing_lodging}{$hdg_editing_lodging.max_children|intval}{else}4{/if}">
          </div>
          <div class="col-md-2 form-group">
            <label>Arrivée / Départ</label>
            <div class="row">
              <div class="col-xs-6"><input type="text" name="checkin_time" class="form-control" value="{if $hdg_editing_lodging}{$hdg_editing_lodging.checkin_time|escape:'html':'UTF-8'}{else}16h00{/if}"></div>
              <div class="col-xs-6"><input type="text" name="checkout_time" class="form-control" value="{if $hdg_editing_lodging}{$hdg_editing_lodging.checkout_time|escape:'html':'UTF-8'}{else}10h00{/if}"></div>
            </div>
          </div>
        </div>

        <div class="hdg-dep-box">
          <h4>Caution / Dépôt de garantie (hors facture séjour — TVA 0 %)</h4>
          <div class="row">
            <div class="col-md-3 form-group">
              <label>Montant de la caution (€)</label>
              <input type="number" step="1" min="0" name="deposit_amount" class="form-control" value="{if $hdg_editing_lodging && isset($hdg_editing_lodging.deposit_amount)}{$hdg_editing_lodging.deposit_amount|floatval}{else}0{/if}">
              <small class="text-muted">0 = aucune caution demandée.</small>
            </div>
            <div class="col-md-4 form-group">
              <label>Mode de dépôt de caution</label>
              <select name="deposit_mode" class="form-control">
                <option value="none" {if !$hdg_editing_lodging || empty($hdg_editing_lodging.deposit_mode) || $hdg_editing_lodging.deposit_mode == 'none'}selected{/if}>Aucune caution</option>
                <option value="onsite_check" {if $hdg_editing_lodging && isset($hdg_editing_lodging.deposit_mode) && $hdg_editing_lodging.deposit_mode == 'onsite_check'}selected{/if}>Chèque non encaissé / espèces à l’arrivée</option>
                <option value="bank_transfer" {if $hdg_editing_lodging && isset($hdg_editing_lodging.deposit_mode) && $hdg_editing_lodging.deposit_mode == 'bank_transfer'}selected{/if}>Virement bancaire avant l’arrivée</option>
                <option value="external_link" {if $hdg_editing_lodging && isset($hdg_editing_lodging.deposit_mode) && $hdg_editing_lodging.deposit_mode == 'external_link'}selected{/if}>Empreinte CB sans débit (lien Swikly, Stripe…)</option>
              </select>
            </div>
            <div class="col-md-5 form-group">
              <label>Lien sécurisé de caution (si empreinte CB externe)</label>
              <input type="url" name="deposit_external_url" class="form-control" value="{if $hdg_editing_lodging && isset($hdg_editing_lodging.deposit_external_url)}{$hdg_editing_lodging.deposit_external_url|escape:'html':'UTF-8'}{/if}" placeholder="https://app.swikly.com/...">
              <small class="text-muted">Inséré en bouton dans l’e-mail de demande de caution.</small>
            </div>
          </div>
          <div class="form-group" style="margin-bottom:0;">
            <label>Modalités de caution affichées au voyageur (checkout &amp; e-mail)</label>
            <textarea name="deposit_instructions" class="form-control" rows="2" placeholder="Ex. Chèque non encaissé à l’ordre de …, restitué sous 7 jours après état des lieux de sortie.">{if $hdg_editing_lodging && isset($hdg_editing_lodging.deposit_instructions)}{$hdg_editing_lodging.deposit_instructions|escape:'html':'UTF-8'}{/if}</textarea>
          </div>
        </div>

        <div class="row">
          <div class="col-md-6 form-group">
            <label>Description du gîte</label>
            <textarea name="description" class="form-control" rows="4">{if $hdg_editing_lodging}{$hdg_editing_lodging.description|escape:'html':'UTF-8'}{/if}</textarea>
          </div>
          <div class="col-md-6 form-group">
            <label>Équipements (1 par ligne)</label>
            <textarea name="amenities" class="form-control" rows="4">{if $hdg_editing_lodging}{$hdg_editing_lodging.amenities|escape:'html':'UTF-8'}{/if}</textarea>
          </div>
        </div>

        <button type="submit" class="btn btn-primary">{if $hdg_editing_lodging}Enregistrer les modifications{else}Créer ce gîte{/if}</button>
        {if $hdg_editing_lodging}
          <a href="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=lodgings" class="btn btn-default">Annuler l’édition</a>
        {/if}
      </form>
    </div>
  {/if}

  {* ==================== TAB 3 : SAISONS ==================== *}
  {if $hdg_active_tab == 'seasons'}
    <div class="panel hdg-card">
      <h3>Ajouter une saison tarifaire</h3>
      <form method="post" action="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=seasons">
        <input type="hidden" name="hdg_action" value="add_season">
        <div class="row">
          <div class="col-md-2 form-group">
            <label>Gîte</label>
            <select name="season_lodging" class="form-control">
              <option value="0">Tous les gîtes</option>
              {foreach from=$hdg_lodgings item=l}
                <option value="{$l.id_lodging|intval}">{$l.name|escape:'html':'UTF-8'}</option>
              {/foreach}
            </select>
          </div>
          <div class="col-md-2 form-group">
            <label>Nom</label>
            <input type="text" name="season_name" class="form-control" placeholder="Haute saison" required>
          </div>
          <div class="col-md-2 form-group">
            <label>Début</label>
            <input type="date" name="season_start" class="form-control" required>
          </div>
          <div class="col-md-2 form-group">
            <label>Fin</label>
            <input type="date" name="season_end" class="form-control" required>
          </div>
          <div class="col-md-1 form-group">
            <label>Prix/nuit</label>
            <input type="number" step="0.01" min="1" name="season_price" class="form-control" required>
          </div>
          <div class="col-md-1 form-group">
            <label>Week-end</label>
            <input type="number" step="0.01" min="0" name="season_weekend_price" class="form-control" placeholder="Opt.">
          </div>
          <div class="col-md-1 form-group">
            <label>Min. nuits</label>
            <input type="number" min="1" name="season_min_nights" class="form-control" value="2">
          </div>
          <div class="col-md-1 form-group">
            <label>Priorité</label>
            <input type="number" name="season_priority" class="form-control" value="10">
          </div>
        </div>
        <button type="submit" class="btn btn-primary">Ajouter la saison</button>
      </form>
    </div>

    <div class="panel hdg-card">
      <h3>Saisons configurées</h3>
      <table class="table table-striped">
        <thead><tr><th>Périmètre</th><th>Nom</th><th>Période</th><th>Prix / nuit</th><th>Week-end</th><th>Min. nuits</th><th>Priorité</th><th>Statut</th><th>Actions</th></tr></thead>
        <tbody>
          {foreach from=$hdg_seasons item=s}
            <tr>
              <td>{$s.lodging_label|escape:'html':'UTF-8'}</td>
              <td><strong>{$s.name|escape:'html':'UTF-8'}</strong></td>
              <td>{$s.date_start_fr|escape:'html':'UTF-8'} → {$s.date_end_fr|escape:'html':'UTF-8'}</td>
              <td>{$s.price_per_night|number_format:2:',':' '} €</td>
              <td>{if $s.weekend_price}{$s.weekend_price|number_format:2:',':' '} €{else}—{/if}</td>
              <td>{$s.min_nights|intval}</td>
              <td>{$s.priority|intval}</td>
              <td>{if $s.active}<span class="label label-success badge badge-success">Active</span>{else}<span class="label label-default badge badge-secondary">Inactive</span>{/if}</td>
              <td>
                <form method="post" action="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=seasons" style="display:inline;">
                  <input type="hidden" name="hdg_action" value="toggle_season">
                  <input type="hidden" name="id_season" value="{$s.id_season|intval}">
                  <button type="submit" class="btn btn-default btn-xs">{if $s.active}Désactiver{else}Activer{/if}</button>
                </form>
                <form method="post" action="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=seasons" style="display:inline;">
                  <input type="hidden" name="hdg_action" value="delete_season">
                  <input type="hidden" name="id_season" value="{$s.id_season|intval}">
                  <button type="submit" class="btn btn-danger btn-xs" onclick="return confirm('Supprimer cette saison ?')">Supprimer</button>
                </form>
              </td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    </div>
  {/if}

  {* ==================== TAB 4 : OPTIONS FACULTATIVES ==================== *}
  {if $hdg_active_tab == 'extras'}
    <div class="panel hdg-card">
      <h3>Ajouter une option facultative</h3>
      <form method="post" action="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=extras">
        <input type="hidden" name="hdg_action" value="add_extra">
        <div class="row">
          <div class="col-md-2 form-group">
            <label>Gîte</label>
            <select name="extra_lodging" class="form-control">
              <option value="0">Tous les gîtes</option>
              {foreach from=$hdg_lodgings item=l}
                <option value="{$l.id_lodging|intval}">{$l.name|escape:'html':'UTF-8'}</option>
              {/foreach}
            </select>
          </div>
          <div class="col-md-3 form-group">
            <label>Nom de l’option</label>
            <input type="text" name="extra_name" class="form-control" placeholder="Ex. Linge de lit" required>
          </div>
          <div class="col-md-3 form-group">
            <label>Description</label>
            <input type="text" name="extra_description" class="form-control" placeholder="Lits faits à l'arrivée">
          </div>
          <div class="col-md-2 form-group">
            <label>Tarif (€)</label>
            <input type="number" step="0.01" min="0" name="extra_price" class="form-control" required>
          </div>
          <div class="col-md-2 form-group">
            <label>Mode de calcul</label>
            <select name="extra_pricing_type" class="form-control">
              <option value="per_stay">Forfait par séjour</option>
              <option value="per_night">Par nuit</option>
              <option value="per_person">Par personne</option>
              <option value="per_person_night">Par personne &amp; nuit</option>
            </select>
          </div>
        </div>
        <button type="submit" class="btn btn-primary">Ajouter l’option</button>
      </form>
    </div>

    <div class="panel hdg-card">
      <h3>Options configurées</h3>
      <table class="table table-striped">
        <thead><tr><th>Périmètre</th><th>Option</th><th>Description</th><th>Tarif</th><th>Mode</th><th>Statut</th><th>Actions</th></tr></thead>
        <tbody>
          {foreach from=$hdg_extras item=ex}
            <tr>
              <td>{$ex.lodging_label|escape:'html':'UTF-8'}</td>
              <td><strong>{$ex.name|escape:'html':'UTF-8'}</strong></td>
              <td>{$ex.description|escape:'html':'UTF-8'}</td>
              <td>{$ex.price|number_format:2:',':' '} €</td>
              <td>{$ex.pricing_label|escape:'html':'UTF-8'}</td>
              <td>{if $ex.active}<span class="label label-success badge badge-success">Active</span>{else}<span class="label label-default badge badge-secondary">Inactive</span>{/if}</td>
              <td>
                <form method="post" action="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=extras" style="display:inline;">
                  <input type="hidden" name="hdg_action" value="toggle_extra">
                  <input type="hidden" name="id_extra" value="{$ex.id_extra|intval}">
                  <button type="submit" class="btn btn-default btn-xs">{if $ex.active}Désactiver{else}Activer{/if}</button>
                </form>
                <form method="post" action="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=extras" style="display:inline;">
                  <input type="hidden" name="hdg_action" value="delete_extra">
                  <input type="hidden" name="id_extra" value="{$ex.id_extra|intval}">
                  <button type="submit" class="btn btn-danger btn-xs" onclick="return confirm('Supprimer cette option ?')">Supprimer</button>
                </form>
              </td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    </div>
  {/if}

  {* ==================== TAB 5 : RÉGLAGES GÉNÉRAUX ==================== *}
  {if $hdg_active_tab == 'settings'}
    <form method="post" action="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=settings">
      <input type="hidden" name="hdg_action" value="save_global">
      <div class="panel hdg-card">
        <h3>Apparence, intégration &amp; sécurité</h3>
        <div class="row">
          <div class="col-md-4 form-group">
            <label>Afficher la vitrine sur la page d’accueil</label>
            <select name="display_on_home" class="form-control">
              <option value="1" {if $hdg_global.display_on_home}selected{/if}>Oui (accueil + page dédiée)</option>
              <option value="0" {if !$hdg_global.display_on_home}selected{/if}>Non (page dédiée uniquement)</option>
            </select>
            <small class="text-muted">Page dédiée : {$hdg_booking_url|escape:'html':'UTF-8'}</small>
          </div>
          <div class="col-md-2 form-group">
            <label>Couleur principale</label>
            <input type="color" name="accent_color" class="form-control" value="{$hdg_global.accent_color|escape:'html':'UTF-8'}">
          </div>
          <div class="col-md-2 form-group">
            <label>Couleur d’accent</label>
            <input type="color" name="secondary_color" class="form-control" value="{$hdg_global.secondary_color|escape:'html':'UTF-8'}">
          </div>
          <div class="col-md-4 form-group">
            <label>Durée du verrou panier (minutes)</label>
            <input type="number" min="5" max="120" name="hold_minutes" class="form-control" value="{$hdg_global.hold_minutes|intval}">
            <small class="text-muted">Empêche deux voyageurs de payer les mêmes dates simultanément.</small>
          </div>
        </div>
        <div class="row">
          <div class="col-md-6 form-group">
            <label>E-mail de contact affiché</label>
            <input type="email" name="contact_email" class="form-control" value="{$hdg_global.contact_email|escape:'html':'UTF-8'}">
          </div>
          <div class="col-md-6 form-group">
            <label>Téléphone affiché (optionnel)</label>
            <input type="text" name="contact_phone" class="form-control" value="{$hdg_global.contact_phone|escape:'html':'UTF-8'}">
          </div>
        </div>
      </div>

      <div class="panel hdg-card">
        <h3>Paiements en attente &amp; demandes automatiques de caution</h3>
        <div class="row">
          <div class="col-md-3 form-group">
            <label>Tempo libération auto (heures)</label>
            <input type="number" min="0" max="720" name="pending_timeout_hours" class="form-control" value="{$hdg_global.pending_timeout_hours|intval}">
            <small class="text-muted">Ex. 72 = 3 jours. <strong>0</strong> = désactivé.</small>
          </div>
          <div class="col-md-3 form-group">
            <label>Annuler la commande à l’expiration</label>
            <select name="pending_auto_cancel_order" class="form-control">
              <option value="1" {if $hdg_global.pending_auto_cancel_order}selected{/if}>Oui (Annulée)</option>
              <option value="0" {if !$hdg_global.pending_auto_cancel_order}selected{/if}>Non (dates seules)</option>
            </select>
            <small class="text-muted">Cohérence calendrier / commandes.</small>
          </div>
          <div class="col-md-3 form-group">
            <label>Demande auto de caution (J-X jours)</label>
            <input type="number" min="0" max="60" name="deposit_auto_request_days" class="form-control" value="{$hdg_global.deposit_auto_request_days|intval}">
            <small class="text-muted">Ex. 7 = envoi auto à J-7 par CRON. <strong>0</strong> = manuel uniquement.</small>
          </div>
          <div class="col-md-3 form-group">
            <label>URL CRON optionnelle</label>
            <input type="text" class="form-control" readonly value="{$hdg_cron_url|escape:'html':'UTF-8'}" onclick="this.select()">
            <small class="text-muted">Purge les options expirées et envoie les demandes de caution dues.</small>
          </div>
        </div>
        <button type="submit" class="btn btn-primary">Enregistrer les réglages généraux</button>
      </div>
    </form>
  {/if}

  {* ==================== TAB 6 : APPLICATION MOBILE & QR CODE ==================== *}
  {if $hdg_active_tab == 'mobile'}
    {if $hdg_pairing}
      <div class="panel hdg-card hdg-qr-card">
        <div class="hdg-qr-card__header">
          <h3>Connexion rapide par QR code — {$hdg_pairing.role_label|escape:'html':'UTF-8'}</h3>
        </div>
        <div class="hdg-qr-card__body">
          <div class="hdg-qr-box">
            {$hdg_pairing.qr_svg nofilter}
          </div>
          <div class="hdg-qr-info">
            <p style="font-size:15px;">
              <strong>Scannez ce QR code depuis l’application Android « HD Gîte Manager »</strong>
              (bouton <em>Scanner un QR code</em> dans l’écran de connexion) pour remplir automatiquement l’adresse, le profil et le token.
            </p>
            <p><strong>Boutique :</strong> <code style="word-break:break-all;">{$hdg_pairing.shop_url|escape:'html':'UTF-8'}</code></p>
            <p><strong>Profil :</strong> <span class="label label-info badge badge-info">{$hdg_pairing.role_label|escape:'html':'UTF-8'}</span></p>
            <p>
              <strong>Token :</strong>
              <code id="hdg-plain-token" style="word-break:break-all;">{$hdg_pairing.token|escape:'html':'UTF-8'}</code>
              <button type="button" class="btn btn-default btn-xs" style="margin-left:8px;"
                onclick="navigator.clipboard && navigator.clipboard.writeText(document.getElementById('hdg-plain-token').textContent); this.textContent='Copié ✓';">
                Copier le token
              </button>
            </p>
            <p class="text-muted" style="font-size:12.5px;margin-bottom:0;">
              Par sécurité, ce QR code est généré localement sur votre serveur (aucun envoi vers un service externe) et n’est affiché qu’<strong>une seule fois</strong> : seule l’empreinte SHA-256 du token est conservée en base.
            </p>
          </div>
        </div>
      </div>
    {/if}

    <div class="panel hdg-card">
      <h3>État &amp; activation de l’API mobile</h3>
      <form method="post" action="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=mobile">
        <input type="hidden" name="hdg_action" value="save_mobile_api">
        <div class="row">
          <div class="col-md-5 form-group">
            <label>Statut de l’API REST mobile</label>
            <select name="api_enabled" class="form-control">
              <option value="1" {if $hdg_api_enabled}selected{/if}>Activée — l’application Android peut se connecter</option>
              <option value="0" {if !$hdg_api_enabled}selected{/if}>Désactivée — toutes les requêtes API sont refusées</option>
            </select>
          </div>
          <div class="col-md-7 form-group">
            <label>URL de la boutique à saisir (ou via QR code)</label>
            <input type="text" class="form-control" readonly value="{$hdg_shop_base_url|escape:'html':'UTF-8'}" onclick="this.select()">
            <small class="text-muted">Endpoint API : <code>{$hdg_api_endpoint_url|escape:'html':'UTF-8'}</code> · En-tête <code>X-Api-Token</code></small>
          </div>
        </div>
        <button type="submit" class="btn btn-primary">Enregistrer l’état de l’API</button>
      </form>
    </div>

    <div class="row">
      <div class="col-md-6">
        <div class="panel hdg-card">
          <h3>Token Propriétaire (accès complet)</h3>
          <p class="text-muted">Permet de tout piloter depuis Android : tableau de bord KPI, planning multi-gîtes, relances mail, confirmation/libération, blocages, réservations téléphoniques, cautions, tarifs et notifications.</p>
          <p>
            <strong>État :</strong>
            {if $hdg_has_owner_token}
              <span class="label label-success badge badge-success">Actif</span>
              <code>{$hdg_owner_token_hint|escape:'html':'UTF-8'}</code>
            {else}
              <span class="label label-warning badge badge-warning">Aucun token généré</span>
            {/if}
          </p>
          <div style="display:flex;flex-wrap:wrap;gap:8px;">
            <form method="post" action="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=mobile" style="display:inline;">
              <input type="hidden" name="hdg_action" value="generate_api_token">
              <input type="hidden" name="token_role" value="owner">
              <button type="submit" class="btn btn-primary" onclick="return confirm('Générer un nouveau token Propriétaire et afficher son QR code ? L’ancien token Propriétaire sera immédiatement révoqué.');">
                {if $hdg_has_owner_token}Régénérer le token (QR code){else}Générer un token &amp; QR code{/if}
              </button>
            </form>
            {if $hdg_has_owner_token}
              <form method="post" action="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=mobile" style="display:inline;">
                <input type="hidden" name="hdg_action" value="revoke_api_token">
                <input type="hidden" name="token_role" value="owner">
                <button type="submit" class="btn btn-danger" onclick="return confirm('Révoquer le token Propriétaire ? Les appareils connectés ne pourront plus accéder à l’API.');">Révoquer</button>
              </form>
            {/if}
          </div>
        </div>
      </div>

      <div class="col-md-6">
        <div class="panel hdg-card">
          <h3>Token Conciergerie / Ménage (optionnel)</h3>
          <p class="text-muted">Accès <strong>lecture seule sans données financières</strong> pour votre équipe ménage / accueil : arrivées &amp; départs du jour, nombre de voyageurs, options à préparer (draps, kit bébé), planning et notes.</p>
          <p>
            <strong>État :</strong>
            {if $hdg_has_concierge_token}
              <span class="label label-success badge badge-success">Actif</span>
              <code>{$hdg_concierge_token_hint|escape:'html':'UTF-8'}</code>
            {else}
              <span class="label label-default badge badge-secondary">Non configuré</span>
            {/if}
          </p>
          <div style="display:flex;flex-wrap:wrap;gap:8px;">
            <form method="post" action="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=mobile" style="display:inline;">
              <input type="hidden" name="hdg_action" value="generate_api_token">
              <input type="hidden" name="token_role" value="concierge">
              <button type="submit" class="btn btn-default" onclick="return confirm('Générer un nouveau token Conciergerie et afficher son QR code ? L’ancien token Conciergerie sera révoqué.');">
                {if $hdg_has_concierge_token}Régénérer le token (QR code){else}Générer un token Conciergerie (QR){/if}
              </button>
            </form>
            {if $hdg_has_concierge_token}
              <form method="post" action="{$hdg_base_url|escape:'html':'UTF-8'}&hdg_tab=mobile" style="display:inline;">
                <input type="hidden" name="hdg_action" value="revoke_api_token">
                <input type="hidden" name="token_role" value="concierge">
                <button type="submit" class="btn btn-danger" onclick="return confirm('Révoquer le token Conciergerie ?');">Révoquer</button>
              </form>
            {/if}
          </div>
        </div>
      </div>
    </div>
  {/if}

  {* ==================== TAB 7 : GUIDE DES OPTIONS ==================== *}
  {if $hdg_active_tab == 'guide'}
    <div class="panel hdg-card hdg-guide">
      <h3>Descriptif complet des options — HD Gîte Manager (par Hervé D)</h3>
      <p>Ce module est compatible nativement de <strong>PrestaShop 1.7.0 à 9.x.x</strong> sans aucune surcharge du cœur.</p>
      <div class="row">
        <div class="col-md-6">
          <h4>1. Gestion multi-gîtes ou gîte unique</h4>
          <p>Créez un ou plusieurs hébergements dans l’onglet <em>Mes Gîtes</em>. Chaque gîte dispose de son propre produit virtuel PrestaShop (sans frais de port), de son calendrier indépendant, de ses photos, équipements, tarifs et capacités. Avec un seul gîte, la vitrine s’affiche directement ; avec plusieurs gîtes, un sélecteur apparaît automatiquement.</p>

          <h4>2. Tarifs nuitée, week-end &amp; saisons</h4>
          <p>Définissez un <strong>tarif de base</strong> et un <strong>tarif week-end</strong> (vendredi &amp; samedi). Ajoutez autant de <strong>saisons</strong> que souhaité (globales ou propres à un gîte) avec un niveau de <strong>priorité</strong> et une durée minimum spécifique (ex. 4 nuits min. en haute saison été).</p>

          <h4>3. Frais de ménage &amp; taxe de séjour</h4>
          <p>Les <strong>frais de ménage</strong> sont ajoutés en forfait fixe par séjour. La <strong>taxe de séjour</strong> est calculée automatiquement selon la formule <code>tarif × adultes × nuits</code> (les enfants sont exonérés).</p>
        </div>
        <div class="col-md-6">
          <h4>4. Options facultatives (4 modes de calcul)</h4>
          <ul>
            <li><strong>Forfait par séjour</strong> : ex. kit bébé, arrivée anticipée.</li>
            <li><strong>Par nuit</strong> : ex. location de vélos, chauffage piscine.</li>
            <li><strong>Par personne</strong> : ex. linge de lit &amp; serviettes.</li>
            <li><strong>Par personne et par nuit</strong> : ex. petit-déjeuner.</li>
          </ul>

          <h4>5. Protection anti-double réservation, paiements différés &amp; relance</h4>
          <p>Au clic sur <em>Réserver</em>, un verrou transactionnel SQL bloque les dates pendant la durée configurée (20 min par défaut). En cas de paiement immédiat (CB, Stripe, PayPal…), la période passe directement à <strong>Confirmée</strong>. En cas de paiement en attente (virement bancaire, chèque…), elle passe à <strong>En attente de confirmation</strong> : les dates restent réservées jusqu’au délai paramétrable (72 h par défaut), passent automatiquement à <strong>Confirmée</strong> dès réception du règlement, ou sont libérées automatiquement à expiration. Un bouton <strong>Relancer par mail</strong> permet d’envoyer en 1 clic un rappel au voyageur directement depuis le tableau des réservations.</p>

          <h4>6. Blocage manuel &amp; export iCal (.ics)</h4>
          <p>Bloquez des dates (entretien, famille) ou saisissez une réservation téléphonique depuis l’onglet <em>Calendrier</em>. Copiez les URLs privées <code>.ics</code> dans Google Calendar, Apple Calendar ou Outlook pour suivre votre planning en temps réel.</p>

          <h4>7. Gestion des cautions / dépôts de garantie</h4>
          <p>Configurez par gîte le montant et le mode de caution (chèque non encaissé / espèces à l’arrivée, virement avant arrivée, ou empreinte CB sans débit via lien externe Swikly / Stripe). La caution reste séparée du total de la commande PrestaShop (TVA 0 %, aucun frais bancaire perdu) et dispose d’un suivi complet sur chaque réservation : <em>Demander par mail</em> (manuel ou auto J-X par CRON), <em>Marquer reçue</em> avec référence, <em>Restituer</em> (avec e-mail de confirmation) ou <em>Retenir</em> (montant + motif).</p>
        </div>
      </div>
    </div>
  {/if}
</div>
