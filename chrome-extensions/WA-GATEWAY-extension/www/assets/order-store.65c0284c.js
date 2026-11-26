import{aB as p,aC as x,aD as f,aE as A,aF as E,ax as B,Q as u,B as D,aG as h,t as y,A as g,h as F,bg as T,cT as b}from"./index.6526aa51.js";import{r as k}from"./items.cd94d18a.js";async function G(t){const r=p();delete t.date_created;try{return await r.request(x(f.shopOrders,t))}catch{}return t}async function I(t){const r=p();delete t.date_created;try{return await r.request(A(f.shopOrders,t.id,t))}catch{}return t}async function N(){return await p().request(E(f.shopOrders,{fields:["*",{order_details:["*",{product:["*"]}]}]}))||[]}async function P(t){await p().request(k(f.shopOrders,t))}function R(){const t=u([]),r=u({}),c=u(),_=u(),v=u(""),w=u(),C=D(()=>{const e=(v.value||"").toLowerCase();return t.value.filter(s=>{var a,i,o,n,d,l,m;return(((a=s.id)==null?void 0:a.toString().includes(e))||((i=s.phone)==null?void 0:i.toLowerCase().includes(e))||((o=s.recipient_name)==null?void 0:o.toLowerCase().includes(e))||((n=s.recipient_phone)==null?void 0:n.toLowerCase().includes(e))||((d=s.recipient_address)==null?void 0:d.toLowerCase().includes(e))||((l=s.recipient_region)==null?void 0:l.toLowerCase().includes(e))||((m=s.delivery_receipt)==null?void 0:m.toLowerCase().includes(e)))&&(w.value?s.status===w.value:!0)}).sort((s,a)=>{var i;return((i=a.date_created)==null?void 0:i.localeCompare(s.date_created||""))||0})});async function O(e){if(!await h().requirePremium("orders"))return;const s=!e.id,a=e.status;if(!e.id)e=await G(e),e&&t.value.push(e);else{const i=await I(e);e.id=i.id}return s?y(g.OrderCreated,{order_id:e.id}):e.status!==a&&y(g.OrderStatusUpdated,{order_id:e.id,status:e.status}),e}async function S(e){const s=t.value.findIndex(a=>a.id===e);if(s!==-1)return t.value.splice(s,1),await P(e)}async function $(e){var i,o;if(!await h().requirePremium("orders"))return!1;let s="";for(const n of e.order_details){const d=n.product,l=(n.quantity||0)*((n.price||0)-(n.discount||0));s+=`- ${d.title} x ${n.quantity} = ${l.toLocaleString()}
`}const a=`
\u{1F6D2} Order #${e.id} (${e.status})

${s}
Harga: ${(i=e.total_price)==null?void 0:i.toLocaleString()} (${e.total_item} item)
Ongkir: ${(e.delivery_fee||0).toLocaleString()} (${e.total_weight} gr)
*TOTAL BAYAR: ${(o=e.total_payment)==null?void 0:o.toLocaleString()}*

\u{1F69A} ${e.recipient_name} (${e.recipient_phone})
${e.recipient_address||""}
${e.recipient_region||""}
${e.delivery_receipt?"Resi: "+e.delivery_receipt:""}
`;return await F(T,{contact:_.value,text:a})}async function L(){t.value=await N(),c.value=[...new Set(t.value.map(e=>e.status))]}function q(){b(async e=>{_.value=e,v.value=e.phone})}return{orders:t,editItem:r,availableStatus:c,searchText:v,statusFilter:w,filteredOrders:C,activeChat:_,init:L,saveOrder:O,removeOrder:S,watchChatChanged:q,sendConfirmation:$}}const Q=B("order",R,{persist:!0});export{Q as u};
//# sourceMappingURL=order-store.65c0284c.js.map
