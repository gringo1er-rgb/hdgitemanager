{* HD Gîte Manager — Vitrine & Moteur de réservation (compatible PS 1.7 à 9.x) *}
<div class="hdg-page" style="--hdg-primary: {$hdg_global.accent_color|escape:'html':'UTF-8'}; --hdg-secondary: {$hdg_global.secondary_color|escape:'html':'UTF-8'};">
  {if $hdg_lodgings|@count > 1}
    <div class="hdg-switcher">
      <div class="hdg-container hdg-switcher__inner">
        <span class="hdg-switcher__label">Choisir un hébergement :</span>
        <div class="hdg-switcher__tabs">
          {foreach from=$hdg_lodgings item=l}
            <a href="{$hdg_booking_url|escape:'html':'UTF-8'}{if $hdg_booking_url|strpos:'?' !== false}&amp;{else}?{/if}lodging={$l.id_lodging|intval}#reserver"
               class="hdg-switcher__tab {if $l.id_lodging == $hdg_current.id_lodging}is-active{/if}">
              {$l.name|escape:'html':'UTF-8'}
              <small>dès {$l.base_price|number_format:0:',':' '} €/nuit</small>
            </a>
          {/foreach}
        </div>
      </div>
    </div>
  {/if}

  {* HERO *}
  <section class="hdg-hero" {if $hdg_current.hero_image_url}style="--hdg-hero-bg: url('{$hdg_current.hero_image_url|escape:'html':'UTF-8'}')"{/if}>
    <div class="hdg-hero__overlay"></div>
    <div class="hdg-container hdg-hero__content">
      <span class="hdg-badge">Réservation directe · Sans frais d’intermédiaire</span>
      <h1 class="hdg-hero__title">{$hdg_current.name|escape:'html':'UTF-8'}</h1>
      {if $hdg_current.subtitle}
        <p class="hdg-hero__subtitle">{$hdg_current.subtitle|escape:'html':'UTF-8'}</p>
      {/if}
      <div class="hdg-hero__meta">
        <span>Jusqu’à {$hdg_current.max_guests|intval} voyageurs</span>
        <span>·</span>
        <span>À partir de {$hdg_min_price|number_format:0:',':' '} € / nuit</span>
        {if $hdg_current.location}
          <span>·</span>
          <span>{$hdg_current.location|escape:'html':'UTF-8'}</span>
        {/if}
      </div>
      <div class="hdg-hero__actions">
        <a href="#reserver" class="hdg-btn hdg-btn--primary">Voir les disponibilités &amp; réserver</a>
        <a href="#decouvrir" class="hdg-btn hdg-btn--ghost">Découvrir le gîte</a>
      </div>
    </div>
  </section>

  {* POINTS CLÉS *}
  <section class="hdg-strip">
    <div class="hdg-container hdg-strip__grid">
      <div class="hdg-strip__item">
        <strong>Capacité</strong>
        <span>Jusqu’à {$hdg_current.max_guests|intval} personnes ({$hdg_current.max_adults|intval} adultes max)</span>
      </div>
      <div class="hdg-strip__item">
        <strong>Séjour minimum</strong>
        <span>{$hdg_current.min_nights|intval} nuit{if $hdg_current.min_nights > 1}s{/if} (selon saison)</span>
      </div>
      <div class="hdg-strip__item">
        <strong>Arrivée / Départ</strong>
        <span>Arrivée {$hdg_current.checkin_time|escape:'html':'UTF-8'} · Départ {$hdg_current.checkout_time|escape:'html':'UTF-8'}</span>
      </div>
      <div class="hdg-strip__item">
        <strong>Paiement sécurisé</strong>
        <span>Confirmation immédiate en ligne</span>
      </div>
    </div>
  </section>

  {* PRÉSENTATION & ÉQUIPEMENTS *}
  <section id="decouvrir" class="hdg-section hdg-section--paper">
    <div class="hdg-container hdg-about">
      <div class="hdg-about__text">
        <span class="hdg-eyebrow">Présentation</span>
        <h2 class="hdg-heading">{$hdg_current.name|escape:'html':'UTF-8'}</h2>
        {foreach from=$hdg_paragraphs item=para}
          <p class="hdg-lead">{$para|escape:'html':'UTF-8'|nl2br}</p>
        {/foreach}
      </div>
      <div class="hdg-about__amenities">
        <h3 class="hdg-subheading">Équipements &amp; confort</h3>
        <ul class="hdg-amenity-list">
          {foreach from=$hdg_amenities item=item}
            <li>
              <span class="hdg-check" aria-hidden="true">✓</span>
              <span>{$item|escape:'html':'UTF-8'}</span>
            </li>
          {/foreach}
        </ul>
      </div>
    </div>
  </section>

  {* MOTEUR DE RÉSERVATION INTERACTIF *}
  <section id="reserver" class="hdg-section hdg-section--booking">
    <div class="hdg-container">
      <div class="hdg-section__head">
        <span class="hdg-eyebrow">Disponibilités en temps réel</span>
        <h2 class="hdg-heading">Réserver votre séjour</h2>
        <p class="hdg-muted">Sélectionnez votre date d’arrivée puis votre date de départ sur le calendrier ci-dessous.</p>
      </div>

      <div
        id="hdg-booking-app"
        class="hdg-booking"
        data-lodging-id="{$hdg_current.id_lodging|intval}"
        data-ajax-url="{$hdg_ajax_url|escape:'html':'UTF-8'}"
        data-unavailable="{$hdg_unavailable_json|escape:'html':'UTF-8'}"
        data-min-nights="{$hdg_current.min_nights|intval}"
        data-max-nights="{$hdg_current.max_nights|intval}"
        data-max-adults="{$hdg_current.max_adults|intval}"
        data-max-children="{$hdg_current.max_children|intval}"
        data-max-guests="{$hdg_current.max_guests|intval}"
      >
        <div class="hdg-calendar-card">
          <div class="hdg-cal-toolbar">
            <button type="button" class="hdg-cal-nav" id="hdg-prev-month" aria-label="Mois précédent">←</button>
            <div class="hdg-cal-legend">
              <span><i class="hdg-dot hdg-dot--free"></i> Disponible</span>
              <span><i class="hdg-dot hdg-dot--selected"></i> Votre séjour</span>
              <span><i class="hdg-dot hdg-dot--busy"></i> Indisponible</span>
            </div>
            <button type="button" class="hdg-cal-nav" id="hdg-next-month" aria-label="Mois suivant">→</button>
          </div>

          <div class="hdg-cal-months" id="hdg-cal-months"></div>

          <div class="hdg-cal-footer">
            <span id="hdg-selection-hint">Cliquez sur un jour disponible pour choisir votre arrivée.</span>
            <button type="button" class="hdg-link-btn" id="hdg-reset-dates" style="display:none;">Effacer les dates</button>
          </div>
        </div>

        <aside class="hdg-summary-card">
          <div class="hdg-dates-pill">
            <div>
              <small>Arrivée</small>
              <strong id="hdg-checkin-display">—</strong>
            </div>
            <span class="hdg-dates-arrow">→</span>
            <div>
              <small>Départ</small>
              <strong id="hdg-checkout-display">—</strong>
            </div>
          </div>

          <div class="hdg-field-grid">
            <div class="hdg-field">
              <label for="hdg-adults">Adultes</label>
              <select id="hdg-adults" class="hdg-select">
                {section name=a start=1 loop=$hdg_current.max_adults+1}
                  <option value="{$smarty.section.a.index}" {if $smarty.section.a.index == 2}selected{/if}>
                    {$smarty.section.a.index} adulte{if $smarty.section.a.index > 1}s{/if}
                  </option>
                {/section}
              </select>
            </div>
            <div class="hdg-field">
              <label for="hdg-children">Enfants</label>
              <select id="hdg-children" class="hdg-select">
                {section name=c start=0 loop=$hdg_current.max_children+1}
                  <option value="{$smarty.section.c.index}">
                    {$smarty.section.c.index} enfant{if $smarty.section.c.index > 1}s{/if}
                  </option>
                {/section}
              </select>
            </div>
          </div>

          {if $hdg_extras|@count > 0}
            <div class="hdg-extras">
              <div class="hdg-extras__title">Options facultatives</div>
              {foreach from=$hdg_extras item=ex}
                <label class="hdg-extra-item">
                  <input type="checkbox" class="hdg-extra-checkbox" value="{$ex.id_extra|intval}">
                  <span class="hdg-extra-info">
                    <strong>{$ex.name|escape:'html':'UTF-8'}</strong>
                    {if $ex.description}<small>{$ex.description|escape:'html':'UTF-8'}</small>{/if}
                  </span>
                  <span class="hdg-extra-price">
                    +{$ex.price|number_format:2:',':' '} € <small>{$ex.pricing_label|escape:'html':'UTF-8'}</small>
                  </span>
                </label>
              {/foreach}
            </div>
          {/if}

          <div id="hdg-quote-error" class="hdg-alert hdg-alert--error" style="display:none;"></div>

          <div id="hdg-quote-box" class="hdg-quote-box" style="display:none;">
            <div class="hdg-quote-line">
              <span id="hdg-q-nights-label">Nuitées</span>
              <strong id="hdg-q-nights-val">0,00 €</strong>
            </div>
            <div class="hdg-quote-line" id="hdg-q-cleaning-row" style="display:none;">
              <span>Frais de ménage</span>
              <strong id="hdg-q-cleaning-val">0,00 €</strong>
            </div>
            <div class="hdg-quote-line" id="hdg-q-tax-row" style="display:none;">
              <span id="hdg-q-tax-label">Taxe de séjour</span>
              <strong id="hdg-q-tax-val">0,00 €</strong>
            </div>
            <div id="hdg-q-extras-rows"></div>
            <div class="hdg-quote-total">
              <span>Total du séjour</span>
              <strong id="hdg-q-total-val">0,00 €</strong>
            </div>
            {if $hdg_deposit_amount > 0}
              <div class="hdg-deposit-note">
                <strong>Caution (non débitée aujourd’hui) : {$hdg_deposit_amount|number_format:2:',':' '} €</strong>
                <small>{$hdg_deposit_mode_label|escape:'html':'UTF-8'}</small>
              </div>
            {/if}
          </div>

          <button type="button" id="hdg-book-btn" class="hdg-btn hdg-btn--primary hdg-btn--full" disabled>
            Choisissez vos dates
          </button>

          <p class="hdg-reassurance">
            Paiement sécurisé · Zéro commission de plateforme · Confirmation immédiate
          </p>
        </aside>
      </div>
    </div>
  </section>

  {* GRILLE TARIFAIRE & INFOS PRATIQUES *}
  <section id="tarifs" class="hdg-section hdg-section--paper">
    <div class="hdg-container">
      <div class="hdg-section__head">
        <span class="hdg-eyebrow">Transparence</span>
        <h2 class="hdg-heading">Tarifs &amp; informations pratiques</h2>
      </div>
      <div class="hdg-info-grid">
        <div class="hdg-info-card">
          <h3>Grille tarifaire — {$hdg_current.name|escape:'html':'UTF-8'}</h3>
          <ul class="hdg-rate-list">
            <li>
              <span>Tarif standard</span>
              <strong>{$hdg_current.base_price|number_format:2:',':' '} € / nuit</strong>
            </li>
            {if $hdg_current.weekend_price > 0}
              <li>
                <span>Tarif week-end (ven. &amp; sam.)</span>
                <strong>{$hdg_current.weekend_price|number_format:2:',':' '} € / nuit</strong>
              </li>
            {/if}
            {foreach from=$hdg_seasons item=s}
              <li>
                <span>{$s.name|escape:'html':'UTF-8'} <small>({$s.min_nights|intval} nuits min.)</small></span>
                <strong>{$s.price_per_night|number_format:2:',':' '} € / nuit</strong>
              </li>
            {/foreach}
          </ul>
        </div>
        <div class="hdg-info-card">
          <h3>Frais &amp; conditions</h3>
          <ul class="hdg-rate-list">
            {if $hdg_current.cleaning_fee > 0}
              <li>
                <span>Ménage de fin de séjour</span>
                <strong>{$hdg_current.cleaning_fee|number_format:2:',':' '} € / séjour</strong>
              </li>
            {/if}
            {if $hdg_current.tourist_tax > 0}
              <li>
                <span>Taxe de séjour</span>
                <strong>{$hdg_current.tourist_tax|number_format:2:',':' '} € / adulte / nuit</strong>
              </li>
            {/if}
            {if $hdg_deposit_amount > 0}
              <li>
                <span>Caution (dépôt de garantie)</span>
                <strong>{$hdg_deposit_amount|number_format:2:',':' '} €</strong>
              </li>
              <li>
                <span>Modalités caution</span>
                <strong>{$hdg_deposit_mode_label|escape:'html':'UTF-8'}</strong>
              </li>
            {/if}
            <li>
              <span>Arrivée / Départ</span>
              <strong>{$hdg_current.checkin_time|escape:'html':'UTF-8'} / {$hdg_current.checkout_time|escape:'html':'UTF-8'}</strong>
            </li>
            {if $hdg_global.contact_phone}
              <li>
                <span>Téléphone</span>
                <strong>{$hdg_global.contact_phone|escape:'html':'UTF-8'}</strong>
              </li>
            {/if}
          </ul>
          <a href="{$hdg_contact_url|escape:'html':'UTF-8'}" class="hdg-btn hdg-btn--outline" style="margin-top:16px;">Nous contacter</a>
        </div>
      </div>
    </div>
  </section>
</div>
