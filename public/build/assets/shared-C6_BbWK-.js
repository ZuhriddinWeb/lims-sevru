import{a3 as p,a0 as u}from"./app-CyRJbuHB.js";import"./i18nGroup-CKJe4DUJ.js";const h={draft:"bg-surface-sunken text-ink-muted dark:bg-white/5",submitted:"bg-aqua-50 text-aqua-700 dark:bg-aqua-800/30 dark:text-aqua-200",partial:"bg-warn-light text-warn-dark dark:bg-warn-dark/25 dark:text-warn-light",received:"bg-ok-light text-ok-dark dark:bg-ok-dark/25 dark:text-ok-light",rejected:"bg-crit-light text-crit-dark dark:bg-crit-dark/25 dark:text-crit-light",cancelled:"bg-surface-sunken text-ink-faint line-through dark:bg-white/5",expired:"bg-crit-light text-crit-dark dark:bg-crit-dark/25 dark:text-crit-light"},b={pending:"text-ink-muted",received:"text-ok-dark dark:text-ok-light",rejected:"text-crit line-through"};function r(t,e){return t&&(t[`name_${e}`]||t.name_uz||t.name_ru||t.code)||""}function c(t={}){return{customer_code:"",state_of_matter:"solid",test_profile_id:null,element_ids:[],quantity:"",quantity_unit:"g",notes:"",svodka_point_id:"",group_code:"",laboratory_group_id:"",...t}}function y(t){var e;return{department_id:((e=t==null?void 0:t.department)==null?void 0:e.id)??"",delivery_date:(t==null?void 0:t.delivery_date)??"",delivery_shift_id:(t==null?void 0:t.delivery_shift_id)??"",svodka_date:(t==null?void 0:t.svodka_date)??"",svodka_shift:(t==null?void 0:t.svodka_shift)??"",laboratory_group_id:(t==null?void 0:t.laboratory_group_id)??"",contact_name:(t==null?void 0:t.contact_name)??"",contact_phone:(t==null?void 0:t.contact_phone)??"",notes:(t==null?void 0:t.notes)??"",items:((t==null?void 0:t.items)??[]).map(a=>c({customer_code:a.customer_code??"",state_of_matter:a.state_of_matter||"solid",test_profile_id:a.test_profile_id??null,element_ids:[...a.element_ids??[]],quantity:a.quantity??"",quantity_unit:a.quantity_unit||"g",notes:a.notes??"",svodka_point_id:a.svodka_point_id??"",group_code:a.group_code??"",laboratory_group_id:a.laboratory_group_id??""}))}}function k(t){return{department_id:t.department_id||null,delivery_date:t.delivery_date||null,delivery_shift_id:t.delivery_shift_id||null,svodka_date:t.svodka_date||null,svodka_shift:t.svodka_shift?Number(t.svodka_shift):null,laboratory_group_id:t.laboratory_group_id?Number(t.laboratory_group_id):null,contact_name:t.contact_name||null,contact_phone:t.contact_phone||null,notes:t.notes||null,items:t.items.map(e=>({customer_code:(e.customer_code||"").trim()||null,state_of_matter:e.state_of_matter||"solid",test_profile_id:e.test_profile_id||null,element_ids:e.element_ids??[],quantity:e.quantity===""||e.quantity===null?null:String(e.quantity).replace(",","."),quantity_unit:e.quantity===""||e.quantity===null?null:e.quantity_unit,notes:(e.notes||"").trim()||null,svodka_point_id:e.svodka_point_id?Number(e.svodka_point_id):null,group_code:(e.group_code||"").trim()||null,laboratory_group_id:e.laboratory_group_id?Number(e.laboratory_group_id):null}))}}function m(t){return[t!=null&&t.delivery_date?u(t.delivery_date):"",(t==null?void 0:t.delivery_shift)||""].filter(Boolean).join(" · ")}function x(t,e){const a=t==null?void 0:t[e];return Array.isArray(a)?a[0]:a||""}function v(t,e){var d;const a=(d=t==null?void 0:t.response)==null?void 0:d.data;if(a!=null&&a.errors){const i=Object.values(a.errors).flat()[0];if(a.message&&String(a.message).startsWith("Qoralama"))return a.message;if(i)return i}return(a==null?void 0:a.message)||e}const o=t=>String(t??"").replace(/[&<>"']/g,e=>({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"})[e]);function q(t,e,a){var l;const d=window.open("","_blank","width=900,height=700");if(!d)return!1;const i=(t.items??[]).map(n=>`
    <tr>
      <td class="c">${n.position}</td>
      <td><b>${o(n.customer_code||"—")}</b></td>
      <td>${o(e(`sreq.form.states.${n.state_of_matter}`))}</td>
      <td>${o([n.profile?r(n.profile,a):"",(n.elements??[]).map(s=>s.symbol).join(", ")].filter(Boolean).join(" · "))}</td>
      <td class="r">${n.quantity!==null&&n.quantity!==void 0?o(n.quantity)+" "+o(n.quantity_unit||""):""}</td>
      <td>${o(n.notes||"")}</td>
      <td class="c">${n.sample?o(n.sample.code):"☐"}</td>
    </tr>`).join(""),_=[[e("sreq.col.department"),t.department?`${t.department.name}${t.department.code?` (${t.department.code})`:""}`:""],[e("sreq.info.submitted"),p(t.submitted_at)],[e("sreq.col.delivery"),m(t)||"—"],t.laboratory_group&&[e("sreq.group.label"),r(t.laboratory_group,a)],[e("sreq.col.contact"),[t.contact_name,t.contact_phone].filter(Boolean).join(", ")||"—"],[e("sreq.form.notes"),t.notes||""]].filter(n=>n&&n[1]);return d.document.write(`<!doctype html><html lang="${a}"><head><meta charset="utf-8">
<title>${o(t.number||"")}</title>
<style>
  @page { size: A4; margin: 14mm; }
  body { font: 12.5px/1.45 system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; color: #111; margin: 0; padding: 20px; }
  .head { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; border-bottom: 2px solid #111; padding-bottom: 10px; }
  h1 { font-size: 17px; margin: 0 0 4px; }
  .num { font: 700 26px/1 ui-monospace, Menlo, Consolas, monospace; letter-spacing: .02em; border: 2px solid #111; padding: 8px 12px; }
  dl { display: grid; grid-template-columns: max-content 1fr; gap: 3px 14px; margin: 12px 0; }
  dt { color: #555; } dd { margin: 0; }
  table { width: 100%; border-collapse: collapse; margin-top: 8px; }
  th, td { border: 1px solid #999; padding: 5px 7px; vertical-align: top; text-align: left; }
  th { background: #f2f2f2; font-weight: 600; font-size: 11.5px; }
  .c { text-align: center; } .r { text-align: right; white-space: nowrap; }
  .sign { display: grid; grid-template-columns: 1fr 1fr; gap: 40px; margin-top: 34px; }
  .sign div { border-top: 1px solid #111; padding-top: 4px; font-size: 11.5px; color: #444; }
  .foot { margin-top: 18px; font-size: 11.5px; color: #555; }
  @media print { body { padding: 0; } }
</style></head><body>
  <div class="head">
    <div><h1>${o(e("sreq.slip.title"))}</h1><div>${o(((l=t.department)==null?void 0:l.name)||"")}</div></div>
    <div class="num">${o(t.number||"")}</div>
  </div>
  <dl>${_.map(([n,s])=>`<dt>${o(n)}</dt><dd>${o(s)}</dd>`).join("")}</dl>
  <table>
    <thead><tr>
      <th class="c">№</th><th>${o(e("sreq.form.code"))}</th><th>${o(e("sreq.form.state"))}</th>
      <th>${o(e("sreq.form.what"))}</th><th class="r">${o(e("sreq.form.quantity"))}</th>
      <th>${o(e("sreq.form.itemNotes"))}</th><th class="c">✓</th>
    </tr></thead>
    <tbody>${i}</tbody>
  </table>
  <div class="sign">
    <div>${o(e("sreq.slip.handed"))}: ${o(t.contact_name||"")} &nbsp; ____________ (${o(e("sreq.slip.sign"))})</div>
    <div>${o(e("sreq.slip.accepted"))}: ______________________ (${o(e("sreq.slip.sign"))})</div>
  </div>
  <p class="foot">${o(e("sreq.slip.footer"))}</p>
  <script>window.onload = function () { window.focus(); window.print(); }<\/script>
</body></html>`),d.document.close(),!0}export{b as I,h as S,v as a,c as b,y as c,m as d,x as f,r as n,q as p,k as t};
