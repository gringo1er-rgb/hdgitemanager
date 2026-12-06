{* Récapitulatif de séjour affiché dans le panier et le tunnel de commande *}
<div class="hdg-checkout-recap" style="--hdg-primary: {$hdg_global.accent_color|escape:'html':'UTF-8'};">
  <div class="hdg-checkout-recap__title">Récapitulatif de votre séjour — {$hdg_res.lodging_name|escape:'html':'UTF-8'}</div>
  <div class="hdg-checkout-recap__grid">
    <div><strong>Arrivée :</strong> {$hdg_checkin_fr|escape:'html':'UTF-8'}{if $hdg_res.checkin_time} ({$hdg_res.checkin_time|escape:'html':'UTF-8'}){/if}</div>
    <div><strong>Départ :</strong> {$hdg_checkout_fr|escape:'html':'UTF-8'}{if $hdg_res.checkout_time} ({$hdg_res.checkout_time|escape:'html':'UTF-8'}){/if}</div>
    <div><strong>Durée :</strong> {$hdg_res.nights|intval} nuit{if $hdg_res.nights > 1}s{/if}</div>
    <div><strong>Voyageurs :</strong> {$hdg_res.adults|intval} adulte{if $hdg_res.adults > 1}s{/if}{if $hdg_res.children > 0}, {$hdg_res.children|intval} enfant{if $hdg_res.children > 1}s{/if}{/if}</div>
  </div>
  <div class="hdg-checkout-recap__breakdown">
    <div><span>Nuitées ({$hdg_res.nights|intval})</span><span>{$hdg_res.nights_total|number_format:2:',':' '} €</span></div>
    {if $hdg_res.cleaning_fee > 0}
      <div><span>Frais de ménage</span><span>{$hdg_res.cleaning_fee|number_format:2:',':' '} €</span></div>
    {/if}
    {if $hdg_res.tourist_tax > 0}
      <div><span>Taxe de séjour</span><span>{$hdg_res.tourist_tax|number_format:2:',':' '} €</span></div>
    {/if}
    {foreach from=$hdg_res.extras item=ex}
      <div><span>Option : {$ex.name|escape:'html':'UTF-8'}</span><span>{$ex.total|number_format:2:',':' '} €</span></div>
    {/foreach}
    <div class="hdg-checkout-recap__total">
      <span>Total du séjour</span>
      <strong>{$hdg_res.total_price|number_format:2:',':' '} €</strong>
    </div>
    {if isset($hdg_res.deposit_amount) && $hdg_res.deposit_amount > 0}
      <div class="hdg-checkout-recap__deposit">
        <div>
          <strong>Caution (non débitée dans cette commande) : {$hdg_res.deposit_amount|number_format:2:',':' '} €</strong>
          — {$hdg_deposit_mode_label|escape:'html':'UTF-8'}
          {if !empty($hdg_res.deposit_instructions)}
            <br><small>{$hdg_res.deposit_instructions|escape:'html':'UTF-8'}</small>
          {/if}
        </div>
      </div>
    {/if}
  </div>
</div>
