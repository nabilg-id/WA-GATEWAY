"use strict";(()=>{
// Sync auth token if redirected from web auth bridge
function _handleWablastAuthHash() {
  try {
    if (typeof window !== "undefined" && window.location && window.location.hash && window.location.hash.includes("wablast_token=")) {
      const _m = window.location.hash.match(/wablast_token=([^&]+)/);
      if (_m && _m[1]) {
        const _tk = decodeURIComponent(_m[1]);
        const _acc = {
          token: _tk,
          is_pro: false,
          subscription_tier: "demo",
          subscription_until: null,
          user: {
            username: "User",
            full_name: "WA Blast User",
            phone: "",
            role: "admin"
          },
          last_verified: 0
        };
        if (typeof chrome !== "undefined" && chrome.storage && chrome.storage.local) {
          chrome.storage.local.set({ wablast_license_account: _acc });
        }
        try {
          localStorage.setItem("wablast_license_account", JSON.stringify(_acc));
        } catch (e) {}
        history.replaceState(null, "", window.location.pathname + window.location.search);
      }
    }
  } catch (e) {}
}
_handleWablastAuthHash();
if (typeof window !== "undefined") {
  window.addEventListener("hashchange", _handleWablastAuthHash);
}
var un=Object.create;var mt=Object.defineProperty;var dn=Object.getOwnPropertyDescriptor;var ln=Object.getOwnPropertyNames;var pn=Object.getPrototypeOf,fn=Object.prototype.hasOwnProperty;var Et=(t,e)=>()=>(e||t((e={exports:{}}).exports,e),e.exports);var _n=(t,e,n,o)=>{if(e&&typeof e=="object"||typeof e=="function")for(let s of ln(e))!fn.call(t,s)&&s!==n&&mt(t,s,{get:()=>e[s],enumerable:!(o=dn(e,s))||o.enumerable});return t};var gt=(t,e,n)=>(n=t!=null?un(pn(t)):{},_n(e||!t||!t.__esModule?mt(n,"default",{value:t,enumerable:!0}):n,t));var Ot=Et((xr,Ke)=>{"use strict";var _e=typeof Reflect=="object"?Reflect:null,At=_e&&typeof _e.apply=="function"?_e.apply:function(e,n,o){return Function.prototype.apply.call(e,n,o)},Ce;_e&&typeof _e.ownKeys=="function"?Ce=_e.ownKeys:Object.getOwnPropertySymbols?Ce=function(e){return Object.getOwnPropertyNames(e).concat(Object.getOwnPropertySymbols(e))}:Ce=function(e){return Object.getOwnPropertyNames(e)};var Tt=Number.isNaN||function(e){return e!==e};function k(){k.init.call(this)}Ke.exports=k;Ke.exports.once=gn;k.EventEmitter=k;k.prototype._events=void 0;k.prototype._eventsCount=0;k.prototype._maxListeners=void 0;var St=10;function xe(t){if(typeof t!="function")throw new TypeError('The "listener" argument must be of type Function. Received type '+typeof t)}Object.defineProperty(k,"defaultMaxListeners",{enumerable:!0,get:function(){return St},set:function(t){if(typeof t!="number"||t<0||Tt(t))throw new RangeError('The value of "defaultMaxListeners" is out of range. It must be a non-negative number. Received '+t+".");St=t}});k.init=function(){(this._events===void 0||this._events===Object.getPrototypeOf(this)._events)&&(this._events=Object.create(null),this._eventsCount=0),this._maxListeners=this._maxListeners||void 0};k.prototype.setMaxListeners=function(e){if(typeof e!="number"||e<0||Tt(e))throw new RangeError('The value of "n" is out of range. It must be a non-negative number. Received '+e+".");return this._maxListeners=e,this};function yt(t){return t._maxListeners===void 0?k.defaultMaxListeners:t._maxListeners}k.prototype.getMaxListeners=function(){return yt(this)};k.prototype.emit=function(e){for(var n=[],o=1;o<arguments.length;o++)n.push(arguments[o]);var s=e==="error",c=this._events;if(c!==void 0)s=s&&c.error===void 0;else if(!s)return!1;if(s){var d;if(n.length>0&&(d=n[0]),d instanceof Error)throw d;var u=new Error("Unhandled error."+(d?" ("+d.message+")":""));throw u.context=d,u}var E=c[e];if(E===void 0)return!1;if(typeof E=="function")At(E,this,n);else for(var w=E.length,N=It(E,w),o=0;o<w;++o)At(N[o],this,n);return!0};function vt(t,e,n,o){var s,c,d;if(xe(n),c=t._events,c===void 0?(c=t._events=Object.create(null),t._eventsCount=0):(c.newListener!==void 0&&(t.emit("newListener",e,n.listener?n.listener:n),c=t._events),d=c[e]),d===void 0)d=c[e]=n,++t._eventsCount;else if(typeof d=="function"?d=c[e]=o?[n,d]:[d,n]:o?d.unshift(n):d.push(n),s=yt(t),s>0&&d.length>s&&!d.warned){d.warned=!0;var u=new Error("Possible EventEmitter memory leak detected. "+d.length+" "+String(e)+" listeners added. Use emitter.setMaxListeners() to increase limit");u.name="MaxListenersExceededWarning",u.emitter=t,u.type=e,u.count=d.length}return t}k.prototype.addListener=function(e,n){return vt(this,e,n,!1)};k.prototype.on=k.prototype.addListener;k.prototype.prependListener=function(e,n){return vt(this,e,n,!0)};function hn(){if(!this.fired)return this.target.removeListener(this.type,this.wrapFn),this.fired=!0,arguments.length===0?this.listener.call(this.target):this.listener.apply(this.target,arguments)}function wt(t,e,n){var o={fired:!1,wrapFn:void 0,target:t,type:e,listener:n},s=hn.bind(o);return s.listener=n,o.wrapFn=s,s}k.prototype.once=function(e,n){return xe(n),this.on(e,wt(this,e,n)),this};k.prototype.prependOnceListener=function(e,n){return xe(n),this.prependListener(e,wt(this,e,n)),this};k.prototype.removeListener=function(e,n){var o,s,c,d,u;if(xe(n),s=this._events,s===void 0)return this;if(o=s[e],o===void 0)return this;if(o===n||o.listener===n)--this._eventsCount===0?this._events=Object.create(null):(delete s[e],s.removeListener&&this.emit("removeListener",e,o.listener||n));else if(typeof o!="function"){for(c=-1,d=o.length-1;d>=0;d--)if(o[d]===n||o[d].listener===n){u=o[d].listener,c=d;break}if(c<0)return this;c===0?o.shift():mn(o,c),o.length===1&&(s[e]=o[0]),s.removeListener!==void 0&&this.emit("removeListener",e,u||n)}return this};k.prototype.off=k.prototype.removeListener;k.prototype.removeAllListeners=function(e){var n,o,s;if(o=this._events,o===void 0)return this;if(o.removeListener===void 0)return arguments.length===0?(this._events=Object.create(null),this._eventsCount=0):o[e]!==void 0&&(--this._eventsCount===0?this._events=Object.create(null):delete o[e]),this;if(arguments.length===0){var c=Object.keys(o),d;for(s=0;s<c.length;++s)d=c[s],d!=="removeListener"&&this.removeAllListeners(d);return this.removeAllListeners("removeListener"),this._events=Object.create(null),this._eventsCount=0,this}if(n=o[e],typeof n=="function")this.removeListener(e,n);else if(n!==void 0)for(s=n.length-1;s>=0;s--)this.removeListener(e,n[s]);return this};function bt(t,e,n){var o=t._events;if(o===void 0)return[];var s=o[e];return s===void 0?[]:typeof s=="function"?n?[s.listener||s]:[s]:n?En(s):It(s,s.length)}k.prototype.listeners=function(e){return bt(this,e,!0)};k.prototype.rawListeners=function(e){return bt(this,e,!1)};k.listenerCount=function(t,e){return typeof t.listenerCount=="function"?t.listenerCount(e):Rt.call(t,e)};k.prototype.listenerCount=Rt;function Rt(t){var e=this._events;if(e!==void 0){var n=e[t];if(typeof n=="function")return 1;if(n!==void 0)return n.length}return 0}k.prototype.eventNames=function(){return this._eventsCount>0?Ce(this._events):[]};function It(t,e){for(var n=new Array(e),o=0;o<e;++o)n[o]=t[o];return n}function mn(t,e){for(;e+1<t.length;e++)t[e]=t[e+1];t.pop()}function En(t){for(var e=new Array(t.length),n=0;n<e.length;++n)e[n]=t[n].listener||t[n];return e}function gn(t,e){return new Promise(function(n,o){function s(d){t.removeListener(e,c),o(d)}function c(){typeof t.removeListener=="function"&&t.removeListener("error",s),n([].slice.call(arguments))}kt(t,e,c,{once:!0}),e!=="error"&&An(t,s,{once:!0})})}function An(t,e,n){typeof t.on=="function"&&kt(t,"error",e,n)}function kt(t,e,n,o){if(typeof t.on=="function")o.once?t.once(e,n):t.on(e,n);else if(typeof t.addEventListener=="function")t.addEventListener(e,function s(c){o.once&&t.removeEventListener(e,s),n(c)});else throw new TypeError('The "emitter" argument must be of type EventEmitter. Received type '+typeof t)}});var Lt=Et(($e,Ve)=>{((t,e)=>{typeof define=="function"&&define.amd?define([],e):typeof Ve=="object"&&typeof $e!="undefined"?Ve.exports=e():t.Papa=e()})($e,function t(){var e=typeof self!="undefined"?self:typeof window!="undefined"?window:e!==void 0?e:{},n,o=!e.document&&!!e.postMessage,s=e.IS_PAPA_WORKER||!1,c={},d=0,u={};function E(r){this._handle=null,this._finished=!1,this._completed=!1,this._halted=!1,this._input=null,this._baseIndex=0,this._partialLine="",this._rowCount=0,this._start=0,this._nextChunk=null,this.isFirstChunk=!0,this._completeResults={data:[],errors:[],meta:{}},function(i){var a=Fe(i);a.chunkSize=parseInt(a.chunkSize),i.step||i.chunk||(a.chunkSize=null),this._handle=new ne(a),(this._handle.streamer=this)._config=a}.call(this,r),this.parseChunk=function(i,a){var p=parseInt(this._config.skipFirstNLines)||0;if(this.isFirstChunk&&0<p){let g=this._config.newline;g||(l=this._config.quoteChar||'"',g=this._handle.guessLineEndings(i,l)),i=[...i.split(g).slice(p)].join(g)}this.isFirstChunk&&O(this._config.beforeFirstChunk)&&(l=this._config.beforeFirstChunk(i))!==void 0&&(i=l),this.isFirstChunk=!1,this._halted=!1;var p=this._partialLine+i,l=(this._partialLine="",this._handle.parse(p,this._baseIndex,!this._finished));if(!this._handle.paused()&&!this._handle.aborted()){if(i=l.meta.cursor,p=(this._finished||(this._partialLine=p.substring(i-this._baseIndex),this._baseIndex=i),l&&l.data&&(this._rowCount+=l.data.length),this._finished||this._config.preview&&this._rowCount>=this._config.preview),s)e.postMessage({results:l,workerId:u.WORKER_ID,finished:p});else if(O(this._config.chunk)&&!a){if(this._config.chunk(l,this._handle),this._handle.paused()||this._handle.aborted())return void(this._halted=!0);this._completeResults=l=void 0}return this._config.step||this._config.chunk||(this._completeResults.data=this._completeResults.data.concat(l.data),this._completeResults.errors=this._completeResults.errors.concat(l.errors),this._completeResults.meta=l.meta),this._completed||!p||!O(this._config.complete)||l&&l.meta.aborted||(this._config.complete(this._completeResults,this._input),this._completed=!0),p||l&&l.meta.paused||this._nextChunk(),l}this._halted=!0},this._sendError=function(i){O(this._config.error)?this._config.error(i):s&&this._config.error&&e.postMessage({workerId:u.WORKER_ID,error:i,finished:!1})}}function w(r){var i;(r=r||{}).chunkSize||(r.chunkSize=u.RemoteChunkSize),E.call(this,r),this._nextChunk=o?function(){this._readChunk(),this._chunkLoaded()}:function(){this._readChunk()},this.stream=function(a){this._input=a,this._nextChunk()},this._readChunk=function(){if(this._finished)this._chunkLoaded();else{if(i=new XMLHttpRequest,this._config.withCredentials&&(i.withCredentials=this._config.withCredentials),o||(i.onload=ue(this._chunkLoaded,this),i.onerror=ue(this._chunkError,this)),i.open(this._config.downloadRequestBody?"POST":"GET",this._input,!o),this._config.downloadRequestHeaders){var a,p=this._config.downloadRequestHeaders;for(a in p)i.setRequestHeader(a,p[a])}var l;this._config.chunkSize&&(l=this._start+this._config.chunkSize-1,i.setRequestHeader("Range","bytes="+this._start+"-"+l));try{i.send(this._config.downloadRequestBody)}catch(g){this._chunkError(g.message)}o&&i.status===0&&this._chunkError()}},this._chunkLoaded=function(){i.readyState===4&&(i.status<200||400<=i.status?this._chunkError():(this._start+=this._config.chunkSize||i.responseText.length,this._finished=!this._config.chunkSize||this._start>=(a=>(a=a.getResponseHeader("Content-Range"))!==null?parseInt(a.substring(a.lastIndexOf("/")+1)):-1)(i),this.parseChunk(i.responseText)))},this._chunkError=function(a){a=i.statusText||a,this._sendError(new Error(a))}}function N(r){(r=r||{}).chunkSize||(r.chunkSize=u.LocalChunkSize),E.call(this,r);var i,a,p=typeof FileReader!="undefined";this.stream=function(l){this._input=l,a=l.slice||l.webkitSlice||l.mozSlice,p?((i=new FileReader).onload=ue(this._chunkLoaded,this),i.onerror=ue(this._chunkError,this)):i=new FileReaderSync,this._nextChunk()},this._nextChunk=function(){this._finished||this._config.preview&&!(this._rowCount<this._config.preview)||this._readChunk()},this._readChunk=function(){var l=this._input,g=(this._config.chunkSize&&(g=Math.min(this._start+this._config.chunkSize,this._input.size),l=a.call(l,this._start,g)),i.readAsText(l,this._config.encoding));p||this._chunkLoaded({target:{result:g}})},this._chunkLoaded=function(l){this._start+=this._config.chunkSize,this._finished=!this._config.chunkSize||this._start>=this._input.size,this.parseChunk(l.target.result)},this._chunkError=function(){this._sendError(i.error)}}function P(r){var i;E.call(this,r=r||{}),this.stream=function(a){return i=a,this._nextChunk()},this._nextChunk=function(){var a,p;if(!this._finished)return a=this._config.chunkSize,i=a?(p=i.substring(0,a),i.substring(a)):(p=i,""),this._finished=!i,this.parseChunk(p)}}function $(r){E.call(this,r=r||{});var i=[],a=!0,p=!1;this.pause=function(){E.prototype.pause.apply(this,arguments),this._input.pause()},this.resume=function(){E.prototype.resume.apply(this,arguments),this._input.resume()},this.stream=function(l){this._input=l,this._input.on("data",this._streamData),this._input.on("end",this._streamEnd),this._input.on("error",this._streamError)},this._checkIsFinished=function(){p&&i.length===1&&(this._finished=!0)},this._nextChunk=function(){this._checkIsFinished(),i.length?this.parseChunk(i.shift()):a=!0},this._streamData=ue(function(l){try{i.push(typeof l=="string"?l:l.toString(this._config.encoding)),a&&(a=!1,this._checkIsFinished(),this.parseChunk(i.shift()))}catch(g){this._streamError(g)}},this),this._streamError=ue(function(l){this._streamCleanUp(),this._sendError(l)},this),this._streamEnd=ue(function(){this._streamCleanUp(),p=!0,this._streamData("")},this),this._streamCleanUp=ue(function(){this._input.removeListener("data",this._streamData),this._input.removeListener("end",this._streamEnd),this._input.removeListener("error",this._streamError)},this)}function ne(r){var i,a,p,l,g=Math.pow(2,53),H=-g,J=/^\s*-?(\d+\.?|\.\d+|\d+\.\d+)([eE][-+]?\d+)?\s*$/,Z=/^((\d{4}-[01]\d-[0-3]\dT[0-2]\d:[0-5]\d:[0-5]\d\.\d+([+-][0-2]\d:[0-5]\d|Z))|(\d{4}-[01]\d-[0-3]\dT[0-2]\d:[0-5]\d:[0-5]\d([+-][0-2]\d:[0-5]\d|Z))|(\d{4}-[01]\d-[0-3]\dT[0-2]\d:[0-5]\d([+-][0-2]\d:[0-5]\d|Z)))$/,S=this,L=0,_=0,Y=!1,m=!1,y=[],f={data:[],errors:[],meta:{}};function B(v){return r.skipEmptyLines==="greedy"?v.join("").trim()==="":v.length===1&&v[0].length===0}function U(){if(f&&p&&(ee("Delimiter","UndetectableDelimiter","Unable to auto-detect delimiting character; defaulted to '"+u.DefaultDelimiter+"'"),p=!1),r.skipEmptyLines&&(f.data=f.data.filter(function(C){return!B(C)})),j()){let C=function(G,x){O(r.transformHeader)&&(G=r.transformHeader(G,x)),y.push(G)};var T=C;if(f)if(Array.isArray(f.data[0])){for(var v=0;j()&&v<f.data.length;v++)f.data[v].forEach(C);f.data.splice(0,1)}else f.data.forEach(C)}function b(C,G){for(var x=r.header?{}:[],I=0;I<C.length;I++){var A=I,q=C[I],q=((R,D)=>(F=>(r.dynamicTypingFunction&&r.dynamicTyping[F]===void 0&&(r.dynamicTyping[F]=r.dynamicTypingFunction(F)),(r.dynamicTyping[F]||r.dynamicTyping)===!0))(R)?D==="true"||D==="TRUE"||D!=="false"&&D!=="FALSE"&&((F=>{if(J.test(F)&&(F=parseFloat(F),H<F&&F<g))return 1})(D)?parseFloat(D):Z.test(D)?new Date(D):D===""?null:D):D)(A=r.header?I>=y.length?"__parsed_extra":y[I]:A,q=r.transform?r.transform(q,A):q);A==="__parsed_extra"?(x[A]=x[A]||[],x[A].push(q)):x[A]=q}return r.header&&(I>y.length?ee("FieldMismatch","TooManyFields","Too many fields: expected "+y.length+" fields but parsed "+I,_+G):I<y.length&&ee("FieldMismatch","TooFewFields","Too few fields: expected "+y.length+" fields but parsed "+I,_+G)),x}var M;f&&(r.header||r.dynamicTyping||r.transform)&&(M=1,!f.data.length||Array.isArray(f.data[0])?(f.data=f.data.map(b),M=f.data.length):f.data=b(f.data,0),r.header&&f.meta&&(f.meta.fields=y),_+=M)}function j(){return r.header&&y.length===0}function ee(v,b,M,T){v={type:v,code:b,message:M},T!==void 0&&(v.row=T),f.errors.push(v)}O(r.step)&&(l=r.step,r.step=function(v){f=v,j()?U():(U(),f.data.length!==0&&(L+=v.data.length,r.preview&&L>r.preview?a.abort():(f.data=f.data[0],l(f,S))))}),this.parse=function(v,b,M){var T=r.quoteChar||'"',T=(r.newline||(r.newline=this.guessLineEndings(v,T)),p=!1,r.delimiter?O(r.delimiter)&&(r.delimiter=r.delimiter(v),f.meta.delimiter=r.delimiter):((T=((C,G,x,I,A)=>{var q,R,D,F;A=A||[",","	","|",";",u.RECORD_SEP,u.UNIT_SEP];for(var pe=0;pe<A.length;pe++){for(var re,me=A[pe],X=0,ie=0,K=0,Q=(D=void 0,new h({comments:I,delimiter:me,newline:G,preview:10}).parse(C)),se=0;se<Q.data.length;se++)x&&B(Q.data[se])?K++:(re=Q.data[se].length,ie+=re,D===void 0?D=re:0<re&&(X+=Math.abs(re-D),D=re));0<Q.data.length&&(ie/=Q.data.length-K),(R===void 0||X<=R)&&(F===void 0||F<ie)&&1.99<ie&&(R=X,q=me,F=ie)}return{successful:!!(r.delimiter=q),bestDelimiter:q}})(v,r.newline,r.skipEmptyLines,r.comments,r.delimitersToGuess)).successful?r.delimiter=T.bestDelimiter:(p=!0,r.delimiter=u.DefaultDelimiter),f.meta.delimiter=r.delimiter),Fe(r));return r.preview&&r.header&&T.preview++,i=v,a=new h(T),f=a.parse(i,b,M),U(),Y?{meta:{paused:!0}}:f||{meta:{paused:!1}}},this.paused=function(){return Y},this.pause=function(){Y=!0,a.abort(),i=O(r.chunk)?"":i.substring(a.getCharIndex())},this.resume=function(){S.streamer._halted?(Y=!1,S.streamer.parseChunk(i,!0)):setTimeout(S.resume,3)},this.aborted=function(){return m},this.abort=function(){m=!0,a.abort(),f.meta.aborted=!0,O(r.complete)&&r.complete(f),i=""},this.guessLineEndings=function(C,T){C=C.substring(0,1048576);var T=new RegExp(V(T)+"([^]*?)"+V(T),"gm"),M=(C=C.replace(T,"")).split("\r"),T=C.split(`
`),C=1<T.length&&T[0].length<M[0].length;if(M.length===1||C)return`
`;for(var G=0,x=0;x<M.length;x++)M[x][0]===`
`&&G++;return G>=M.length/2?`\r
`:"\r"}}function V(r){return r.replace(/[.*+?^${}()|[\]\\]/g,"\\$&")}function h(r){var i=(r=r||{}).delimiter,a=r.newline,p=r.comments,l=r.step,g=r.preview,H=r.fastMode,J=null,Z=!1,S=r.quoteChar==null?'"':r.quoteChar,L=S;if(r.escapeChar!==void 0&&(L=r.escapeChar),(typeof i!="string"||-1<u.BAD_DELIMITERS.indexOf(i))&&(i=","),p===i)throw new Error("Comment character same as delimiter");p===!0?p="#":(typeof p!="string"||-1<u.BAD_DELIMITERS.indexOf(p))&&(p=!1),a!==`
`&&a!=="\r"&&a!==`\r
`&&(a=`
`);var _=0,Y=!1;this.parse=function(m,y,f){if(typeof m!="string")throw new Error("Input must be a string");var B=m.length,U=i.length,j=a.length,ee=p.length,v=O(l),b=[],M=[],T=[],C=_=0;if(!m)return X();if(H||H!==!1&&m.indexOf(S)===-1){for(var G=m.split(a),x=0;x<G.length;x++){if(T=G[x],_+=T.length,x!==G.length-1)_+=a.length;else if(f)return X();if(!p||T.substring(0,ee)!==p){if(v){if(b=[],F(T.split(i)),ie(),Y)return X()}else F(T.split(i));if(g&&g<=x)return b=b.slice(0,g),X(!0)}}return X()}for(var I=m.indexOf(i,_),A=m.indexOf(a,_),q=new RegExp(V(L)+V(S),"g"),R=m.indexOf(S,_);;)if(m[_]===S)for(R=_,_++;;){if((R=m.indexOf(S,R+1))===-1)return f||M.push({type:"Quotes",code:"MissingQuotes",message:"Quoted field unterminated",row:b.length,index:_}),re();if(R===B-1)return re(m.substring(_,R).replace(q,S));if(S===L&&m[R+1]===L)R++;else if(S===L||R===0||m[R-1]!==L){I!==-1&&I<R+1&&(I=m.indexOf(i,R+1));var D=pe((A=A!==-1&&A<R+1?m.indexOf(a,R+1):A)===-1?I:Math.min(I,A));if(m.substr(R+1+D,U)===i){T.push(m.substring(_,R).replace(q,S)),m[_=R+1+D+U]!==S&&(R=m.indexOf(S,_)),I=m.indexOf(i,_),A=m.indexOf(a,_);break}if(D=pe(A),m.substring(R+1+D,R+1+D+j)===a){if(T.push(m.substring(_,R).replace(q,S)),me(R+1+D+j),I=m.indexOf(i,_),R=m.indexOf(S,_),v&&(ie(),Y))return X();if(g&&b.length>=g)return X(!0);break}M.push({type:"Quotes",code:"InvalidQuotes",message:"Trailing quote on quoted field is malformed",row:b.length,index:_}),R++}}else if(p&&T.length===0&&m.substring(_,_+ee)===p){if(A===-1)return X();_=A+j,A=m.indexOf(a,_),I=m.indexOf(i,_)}else if(I!==-1&&(I<A||A===-1))T.push(m.substring(_,I)),_=I+U,I=m.indexOf(i,_);else{if(A===-1)break;if(T.push(m.substring(_,A)),me(A+j),v&&(ie(),Y))return X();if(g&&b.length>=g)return X(!0)}return re();function F(K){b.push(K),C=_}function pe(K){var Q=0;return Q=K!==-1&&(K=m.substring(R+1,K))&&K.trim()===""?K.length:Q}function re(K){return f||(K===void 0&&(K=m.substring(_)),T.push(K),_=B,F(T),v&&ie()),X()}function me(K){_=K,F(T),T=[],A=m.indexOf(a,_)}function X(K){if(r.header&&!y&&b.length&&!Z){var Q=b[0],se=Object.create(null),Ge=new Set(Q);let _t=!1;for(let fe=0;fe<Q.length;fe++){let oe=Q[fe];if(se[oe=O(r.transformHeader)?r.transformHeader(oe,fe):oe]){let Ee,ht=se[oe];for(;Ee=oe+"_"+ht,ht++,Ge.has(Ee););Ge.add(Ee),Q[fe]=Ee,se[oe]++,_t=!0,(J=J===null?{}:J)[Ee]=oe}else se[oe]=1,Q[fe]=oe;Ge.add(oe)}Z=!0}return{data:b,errors:M,meta:{delimiter:i,linebreak:a,aborted:Y,truncated:!!K,cursor:C+(y||0),renamedHeaders:J}}}function ie(){l(X()),b=[],M=[]}},this.abort=function(){Y=!0},this.getCharIndex=function(){return _}}function W(r){var i=r.data,a=c[i.workerId],p=!1;if(i.error)a.userError(i.error,i.file);else if(i.results&&i.results.data){var l={abort:function(){p=!0,pt(i.workerId,{data:[],errors:[],meta:{aborted:!0}})},pause:ft,resume:ft};if(O(a.userStep)){for(var g=0;g<i.results.data.length&&(a.userStep({data:i.results.data[g],errors:i.results.errors,meta:i.results.meta},l),!p);g++);delete i.results}else O(a.userChunk)&&(a.userChunk(i.results,l,i.file),delete i.results)}i.finished&&!p&&pt(i.workerId,i.results)}function pt(r,i){var a=c[r];O(a.userComplete)&&a.userComplete(i),a.terminate(),delete c[r]}function ft(){throw new Error("Not implemented.")}function Fe(r){if(typeof r!="object"||r===null)return r;var i,a=Array.isArray(r)?[]:{};for(i in r)a[i]=Fe(r[i]);return a}function ue(r,i){return function(){r.apply(i,arguments)}}function O(r){return typeof r=="function"}return u.parse=function(r,i){var a=(i=i||{}).dynamicTyping||!1;if(O(a)&&(i.dynamicTypingFunction=a,a={}),i.dynamicTyping=a,i.transform=!!O(i.transform)&&i.transform,!i.worker||!u.WORKERS_SUPPORTED)return a=null,u.NODE_STREAM_INPUT,typeof r=="string"?(r=(p=>p.charCodeAt(0)!==65279?p:p.slice(1))(r),a=new(i.download?w:P)(i)):r.readable===!0&&O(r.read)&&O(r.on)?a=new $(i):(e.File&&r instanceof File||r instanceof Object)&&(a=new N(i)),a.stream(r);(a=(()=>{var p;return!!u.WORKERS_SUPPORTED&&(p=(()=>{var l=e.URL||e.webkitURL||null,g=t.toString();return u.BLOB_URL||(u.BLOB_URL=l.createObjectURL(new Blob(["var global = (function() { if (typeof self !== 'undefined') { return self; } if (typeof window !== 'undefined') { return window; } if (typeof global !== 'undefined') { return global; } return {}; })(); global.IS_PAPA_WORKER=true; ","(",g,")();"],{type:"text/javascript"})))})(),(p=new e.Worker(p)).onmessage=W,p.id=d++,c[p.id]=p)})()).userStep=i.step,a.userChunk=i.chunk,a.userComplete=i.complete,a.userError=i.error,i.step=O(i.step),i.chunk=O(i.chunk),i.complete=O(i.complete),i.error=O(i.error),delete i.worker,a.postMessage({input:r,config:i,workerId:a.id})},u.unparse=function(r,i){var a=!1,p=!0,l=",",g=`\r
`,H='"',J=H+H,Z=!1,S=null,L=!1,_=((()=>{if(typeof i=="object"){if(typeof i.delimiter!="string"||u.BAD_DELIMITERS.filter(function(y){return i.delimiter.indexOf(y)!==-1}).length||(l=i.delimiter),typeof i.quotes!="boolean"&&typeof i.quotes!="function"&&!Array.isArray(i.quotes)||(a=i.quotes),typeof i.skipEmptyLines!="boolean"&&typeof i.skipEmptyLines!="string"||(Z=i.skipEmptyLines),typeof i.newline=="string"&&(g=i.newline),typeof i.quoteChar=="string"&&(H=i.quoteChar),typeof i.header=="boolean"&&(p=i.header),Array.isArray(i.columns)){if(i.columns.length===0)throw new Error("Option columns is empty");S=i.columns}i.escapeChar!==void 0&&(J=i.escapeChar+H),i.escapeFormulae instanceof RegExp?L=i.escapeFormulae:typeof i.escapeFormulae=="boolean"&&i.escapeFormulae&&(L=/^[=+\-@\t\r].*$/)}})(),new RegExp(V(H),"g"));if(typeof r=="string"&&(r=JSON.parse(r)),Array.isArray(r)){if(!r.length||Array.isArray(r[0]))return Y(null,r,Z);if(typeof r[0]=="object")return Y(S||Object.keys(r[0]),r,Z)}else if(typeof r=="object")return typeof r.data=="string"&&(r.data=JSON.parse(r.data)),Array.isArray(r.data)&&(r.fields||(r.fields=r.meta&&r.meta.fields||S),r.fields||(r.fields=Array.isArray(r.data[0])?r.fields:typeof r.data[0]=="object"?Object.keys(r.data[0]):[]),Array.isArray(r.data[0])||typeof r.data[0]=="object"||(r.data=[r.data])),Y(r.fields||[],r.data||[],Z);throw new Error("Unable to serialize unrecognized input");function Y(y,f,B){var U="",j=(typeof y=="string"&&(y=JSON.parse(y)),typeof f=="string"&&(f=JSON.parse(f)),Array.isArray(y)&&0<y.length),ee=!Array.isArray(f[0]);if(j&&p){for(var v=0;v<y.length;v++)0<v&&(U+=l),U+=m(y[v],v);0<f.length&&(U+=g)}for(var b=0;b<f.length;b++){var M=(j?y:f[b]).length,T=!1,C=j?Object.keys(f[b]).length===0:f[b].length===0;if(B&&!j&&(T=B==="greedy"?f[b].join("").trim()==="":f[b].length===1&&f[b][0].length===0),B==="greedy"&&j){for(var G=[],x=0;x<M;x++){var I=ee?y[x]:x;G.push(f[b][I])}T=G.join("").trim()===""}if(!T){for(var A=0;A<M;A++){0<A&&!C&&(U+=l);var q=j&&ee?y[A]:A;U+=m(f[b][q],A)}b<f.length-1&&(!B||0<M&&!C)&&(U+=g)}}return U}function m(y,f){var B,U;return y==null?"":y.constructor===Date?JSON.stringify(y).slice(1,25):(U=!1,L&&typeof y=="string"&&L.test(y)&&(y="'"+y,U=!0),B=y.toString().replace(_,J),(U=U||a===!0||typeof a=="function"&&a(y,f)||Array.isArray(a)&&a[f]||((j,ee)=>{for(var v=0;v<ee.length;v++)if(-1<j.indexOf(ee[v]))return!0;return!1})(B,u.BAD_DELIMITERS)||-1<B.indexOf(l)||B.charAt(0)===" "||B.charAt(B.length-1)===" ")?H+B+H:B)}},u.RECORD_SEP=String.fromCharCode(30),u.UNIT_SEP=String.fromCharCode(31),u.BYTE_ORDER_MARK="\uFEFF",u.BAD_DELIMITERS=["\r",`
`,'"',u.BYTE_ORDER_MARK],u.WORKERS_SUPPORTED=!o&&!!e.Worker,u.NODE_STREAM_INPUT=1,u.LocalChunkSize=10485760,u.RemoteChunkSize=5242880,u.DefaultDelimiter=",",u.Parser=h,u.ParserHandle=ne,u.NetworkStreamer=w,u.FileStreamer=N,u.StringStreamer=P,u.ReadableStreamStreamer=$,e.jQuery&&((n=e.jQuery).fn.parse=function(r){var i=r.config||{},a=[];return this.each(function(g){if(!(n(this).prop("tagName").toUpperCase()==="INPUT"&&n(this).attr("type").toLowerCase()==="file"&&e.FileReader)||!this.files||this.files.length===0)return!0;for(var H=0;H<this.files.length;H++)a.push({file:this.files[H],inputElem:this,instanceConfig:n.extend({},i)})}),p(),this;function p(){if(a.length===0)O(r.complete)&&r.complete();else{var g,H,J,Z,S=a[0];if(O(r.before)){var L=r.before(S.file,S.inputElem);if(typeof L=="object"){if(L.action==="abort")return g="AbortError",H=S.file,J=S.inputElem,Z=L.reason,void(O(r.error)&&r.error({name:g},H,J,Z));if(L.action==="skip")return void l();typeof L.config=="object"&&(S.instanceConfig=n.extend(S.instanceConfig,L.config))}else if(L==="skip")return void l()}var _=S.instanceConfig.complete;S.instanceConfig.complete=function(Y){O(_)&&_(Y,S.file,S.inputElem),l()},u.parse(S.file,S.instanceConfig)}}function l(){a.splice(0,1),p()}}),s&&(e.onmessage=function(r){r=r.data,u.WORKER_ID===void 0&&r&&(u.WORKER_ID=r.workerId),typeof r.input=="string"?e.postMessage({workerId:u.WORKER_ID,results:u.parse(r.input,r.config),finished:!0}):(e.File&&r.input instanceof File||r.input instanceof Object)&&(r=u.parse(r.input,r.config))&&e.postMessage({workerId:u.WORKER_ID,results:r,finished:!0})}),(w.prototype=Object.create(E.prototype)).constructor=w,(N.prototype=Object.create(E.prototype)).constructor=N,(P.prototype=Object.create(P.prototype)).constructor=P,($.prototype=Object.create(E.prototype)).constructor=$,u})});var Dt=gt(Ot());var je,De=0,z=new Array(256);for(let t=0;t<256;t++)z[t]=(t+256).toString(16).substring(1);var Sn=(()=>{let t=typeof crypto!="undefined"?crypto:typeof window!="undefined"?window.crypto||window.msCrypto:void 0;if(t!==void 0){if(t.randomBytes!==void 0)return t.randomBytes;if(t.getRandomValues!==void 0)return e=>{let n=new Uint8Array(e);return t.getRandomValues(n),n}}return e=>{let n=[];for(let o=e;o>0;o--)n.push(Math.floor(Math.random()*256));return n}})(),Ct=4096;function xt(){(je===void 0||De+16>Ct)&&(De=0,je=Sn(Ct));let t=Array.prototype.slice.call(je,De,De+=16);return t[6]=t[6]&15|64,t[8]=t[8]&63|128,z[t[0]]+z[t[1]]+z[t[2]]+z[t[3]]+"-"+z[t[4]]+z[t[5]]+"-"+z[t[6]]+z[t[7]]+"-"+z[t[8]]+z[t[9]]+"-"+z[t[10]]+z[t[11]]+z[t[12]]+z[t[13]]+z[t[14]]+z[t[15]]}var Tn={undefined:()=>0,boolean:()=>4,number:()=>8,string:t=>2*t.length,object:t=>t?Object.keys(t).reduce((e,n)=>ze(n)+ze(t[n])+e,0):0},ze=t=>Tn[typeof t](t),ge=class extends Dt.EventEmitter{constructor(e){super(),this.setMaxListeners(1/0),this.wall=e,e.listen(n=>{Array.isArray(n)?n.forEach(o=>this._emit(o)):this._emit(n)}),this._sendingQueue=[],this._sending=!1,this._maxMessageSize=32*1024*1024}send(e,n){return this._send([{event:e,payload:n}])}getEvents(){return this._events}on(e,n){return super.on(e,o=>{n({...o,respond:s=>this.send(o.eventResponseKey,s)})})}_emit(e){typeof e=="string"?this.emit(e):this.emit(e.event,e.payload)}_send(e){return this._sendingQueue.push(e),this._nextSend()}_nextSend(){if(!this._sendingQueue.length||this._sending)return Promise.resolve();this._sending=!0;let e=this._sendingQueue.shift(),n=e[0],o=`${n.event}.${xt()}`,s=o+".result";return new Promise((c,d)=>{let u=[],E=w=>{if(w!==void 0&&w._chunkSplit){let N=w._chunkSplit;u=[...u,...w.data],N.lastChunk&&(this.off(s,E),c(u))}else this.off(s,E),c(w)};this.on(s,E);try{let w=e.map(N=>({...N,payload:{data:N.payload,eventResponseKey:s}}));this.wall.send(w)}catch(w){let N="Message length exceeded maximum allowed length.";if(w.message===N&&Array.isArray(n.payload)){let P=ze(n);if(P>this._maxMessageSize){let $=Math.ceil(P/this._maxMessageSize),ne=Math.ceil(n.payload.length/$),V=n.payload;for(let h=0;h<$;h++){let W=Math.min(V.length,ne);this.wall.send([{event:n.event,payload:{_chunkSplit:{count:$,lastChunk:h===$-1},data:V.splice(0,W)}}])}}}}this._sending=!1,setTimeout(()=>this._nextSend(),16)})}};var Nt=(t,e)=>{window.addEventListener("message",n=>{if(n.source===window&&n.data.from!==void 0&&n.data.from===e){let o=n.data[0],s=t.getEvents();for(let c in s)c===o.event&&s[c](o.payload)}},!1)};var Un=gt(Lt());var Ae="TEST",Mt="KEEPALIVE";var Se="BLAST_PROGRESS",Te="CAMPAIGN_PROGRESS",ye="WASTATUS_CHANGED",ve="CHAT_CHANGED",we="MESSAGE_UPDATED";var yn="GET_URL",vn="GET_PROFILE",wn="GET_WASTATUS";var bn="CHECK_INTERNAL",Rn="INJECT_STORE";var he="CHECK_PREMIUM";var Pt="SHOW_DRAWER";var In="CONTACT_EXISTS",kn="OPEN_CHAT",On="CHECK_NUMBERS",Ye="SEND_MESSAGE",Cn="SEND_STORY",qe="BLAST_MESSAGES",Xe="STOP_BLAST",xn="GET_ACTIVE_CHAT",Dn="GET_CONTACTS",Nn="GET_LABELS",Ln="GET_LABEL_CONTACTS",Mn="GET_GROUPS",Pn="GET_GROUP_MEMBERS";var be="CAPTURE_SENTRY";var Ut=[Ae,yn,vn,wn,On,Ye,Cn,qe,Xe,kn,xn,In,Dn,Nn,Ln,Mn,Pn,bn,Rn];var Re="REPORT_DIAGNOSTIC";function Wt(t){return t&&(t.match(/^\d+\-\d+$/)||t.endsWith("@g.us")?t.replace("@g.us",""):(t=t.replace("@c.us","").replace("@lid","").replace(/[^0-9]/g,""),t.startsWith("08")&&(t=`62${parseInt(t)}`),t))}function ae(t,e,n,o,s,c={}){var d;try{if(!(typeof chrome!="undefined"&&!!((d=chrome==null?void 0:chrome.runtime)!=null&&d.id)))return;let E={context:t,message:n,stack:o,level:e,extra:s,tags:c.tags,fingerprint:c.fingerprint};chrome.runtime.sendMessage({event:be,payload:E},()=>{chrome.runtime.lastError})}catch{}}function Wn(){if(!document.body)return"";let t=document.body.innerHTML.replace(/<.*>?/gm,"").replace(/{.*}?/gm,""),e=document.body.innerText;return t+e}function Hn(t){let e=/[\+]?[(]?[0-9]{2,4}[)]?[ \-0-9]{8,16}/gim,n=t.match(e),o=n==null?void 0:n.filter(c=>c.startsWith("08")||c.startsWith("62")||c.startsWith("+")).map(c=>Wt(c));return[...new Set(o)]}function Ht(){return Hn(Wn())}var Ie="https://web.whatsapp.com/";function ce(t){var e;!((e=chrome==null?void 0:chrome.runtime)!=null&&e.id)||chrome.runtime.sendMessage(t,n=>{chrome.runtime.lastError})}var ke=0,Bt=380,Bn=Bt,Ne=48;
function repositionFab(){
  let fab=document.getElementById("wablast-fab");
  let menu=document.getElementById("wablast-quick-menu");
  if(!fab)return;

  let sidebar=document.getElementById("wablast");
  let isSidebarOpen=sidebar&&(sidebar.style.visibility==="visible"&&sidebar.style.opacity!=="0");
  let sidebarW=isSidebarOpen?Math.min(Bt,window.innerWidth):0;

  if(isSidebarOpen){
    fab.style.display="none";
    fab.style.visibility="hidden";
    fab.style.pointerEvents="none";
    if(menu)menu.style.display="none";
  }else{
    fab.style.display="flex";
    fab.style.visibility="visible";
    fab.style.pointerEvents="auto";
  }

  let saved=null;
  try{saved=JSON.parse(localStorage.getItem("wablast_fab_pos"))}catch(e){}

  if(saved&&typeof saved.x==="number"&&typeof saved.y==="number"&&saved.x<window.innerWidth-50&&saved.y<window.innerHeight-50){
    let maxAllowedX=Math.max(10,window.innerWidth-68-sidebarW);
    let posX=Math.max(10,Math.min(maxAllowedX,saved.x));
    let posY=Math.max(10,Math.min(window.innerHeight-68,saved.y));
    fab.style.left=posX+"px";
    fab.style.top=posY+"px";
    fab.style.right="auto";
    fab.style.bottom="auto";
  }else{
    if(saved&&(saved.x>=window.innerWidth-50||saved.y>=window.innerHeight-50)){
      try{localStorage.removeItem("wablast_fab_pos")}catch(e){}
    }
    let rightOffset=isSidebarOpen?(window.innerWidth<=480?16:(sidebarW+16)):24;
    fab.style.right=rightOffset+"px";
    fab.style.bottom="24px";
    fab.style.left="auto";
    fab.style.top="auto";
  }

  fab.style.opacity=isSidebarOpen?"0":"1";
  fab.style.transform="scale(1)";

  if(!isSidebarOpen&&menu&&menu.style.display==="block"){
    const r=fab.getBoundingClientRect();
    let mLeft=r.left-234;
    if(mLeft<10)mLeft=r.right+10;
    let mTop=r.top-360;
    if(mTop<10)mTop=10;
    if(mTop+390>window.innerHeight)mTop=Math.max(10,window.innerHeight-400);
    menu.style.left=mLeft+"px";
    menu.style.top=mTop+"px";
  }
}
function mountFloatingWidget(){
if (!document.getElementById("wablast-floating-style")) {
  let style=document.createElement("style");
  style.id="wablast-floating-style";
  style.textContent=`
#wablast-fab, .wablast-floating-btn, [data-widget="wablast-floating-btn"] {
  width: 58px !important;
  height: 58px !important;
  min-width: 58px !important;
  min-height: 58px !important;
  max-width: 58px !important;
  max-height: 58px !important;
  aspect-ratio: 1 / 1 !important;
  border-radius: 50% !important;
  border-radius: 9999px !important;
  box-sizing: border-box !important;
  overflow: hidden !important;
  padding: 0 !important;
  background: linear-gradient(135deg, #00a884 0%, #128c7e 100%) !important;
  box-shadow: 0 10px 25px rgba(0, 168, 132, 0.45), 0 4px 10px rgba(0, 0, 0, 0.35) !important;
  border: 2px solid rgba(255, 255, 255, 0.4) !important;
  -webkit-mask-image: -webkit-radial-gradient(white, black) !important;
  transition: right 0.25s cubic-bezier(0.16, 1, 0.3, 1), transform 0.2s ease, box-shadow 0.15s ease !important;
}
#wablast-floating-btn:hover, #wablast-fab:hover {
  transform: scale(1.08) !important;
  box-shadow: 0 14px 30px rgba(0, 168, 132, 0.55), 0 6px 14px rgba(0, 0, 0, 0.4) !important;
}
`;document.head.appendChild(style); }

  if(document.getElementById("wablast-fab-root"))return;
  const root=document.createElement("div");
  root.id="wablast-fab-root";
  const iconUrl=chrome.runtime.getURL("icons/icon-48x48.png");

  // Determine current theme (default: light)
  let currentTheme = "light";
  try {
    currentTheme = localStorage.getItem("wablast_theme") || "light";
  } catch(e) {}

  root.innerHTML=`
    <div id="wablast-fab" class="wablast-floating-btn" data-widget="wablast-floating-btn" title="WA Blast - Geser untuk pindah / Klik untuk menu" style="position:fixed;z-index:999999;width:58px;height:58px;min-width:58px;min-height:58px;max-width:58px;max-height:58px;aspect-ratio:1/1;box-sizing:border-box;border-radius:50%;overflow:hidden;padding:0;background:linear-gradient(135deg,#00a884 0%,#128c7e 100%);box-shadow:0 8px 24px rgba(0,168,132,0.45),0 3px 8px rgba(0,0,0,0.35);border:2px solid rgba(255,255,255,0.4);display:flex;align-items:center;justify-content:center;cursor:grab;user-select:none;touch-action:none;transition:transform 0.15s ease,box-shadow 0.15s ease;">
      <svg width="28" height="28" viewBox="0 0 24 24" fill="none" style="pointer-events:none;filter:drop-shadow(0 2px 4px rgba(0,0,0,0.25));display:block;">
        <path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z" stroke="#ffffff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
        <path d="M13 7.5l-3.5 5h4l-2 5 5.5-7h-4l2-3z" fill="#ffffff"/>
      </svg>
    </div>
    <div id="wablast-quick-menu" style="position:fixed;z-index:999999;display:none;width:250px;max-height:min(420px, calc(100vh - 24px));overflow-y:auto;overflow-x:hidden;border-radius:14px;padding:8px;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;backdrop-filter:blur(14px);transition:all 0.2s ease;">
      <div id="wablast-menu-header" style="display:flex;align-items:center;justify-content:space-between;padding:6px 10px;margin-bottom:6px;">
        <div style="display:flex;align-items:center;gap:6px;">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z" stroke="#00a884" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><path d="M13 7.5l-3.5 5h4l-2 5 5.5-7h-4l2-3z" fill="#00a884"/></svg>
          <span style="font-weight:800;font-size:12px;color:#00a884;letter-spacing:0.8px;">WA BLAST PRO</span>
        </div>
        <span id="wablast-close-menu" style="cursor:pointer;font-size:14px;font-weight:bold;padding:0 4px;">✕</span>
      </div>
      <div class="wablast-item" data-to="/side/blast" style="display:flex;align-items:center;gap:10px;padding:8px 10px;border-radius:8px;cursor:pointer;font-size:13px;font-weight:600;margin-bottom:2px;">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 2L11 13"/><path d="M22 2l-7 20-4-9-9-4 20-7z"/></svg><span>Blast</span>
      </div>
      <div class="wablast-item" data-to="/side/campaign" style="display:flex;align-items:center;gap:10px;padding:8px 10px;border-radius:8px;cursor:pointer;font-size:13px;font-weight:600;margin-bottom:2px;">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="20" x2="12" y2="10"/><line x1="18" y1="20" x2="18" y2="4"/><line x1="6" y1="20" x2="6" y2="16"/></svg><span>Campaign</span>
      </div>
      <div class="wablast-item" data-to="/side/list" style="display:flex;align-items:center;gap:10px;padding:8px 10px;border-radius:8px;cursor:pointer;font-size:13px;margin-bottom:2px;">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg><span>Contact Label</span>
      </div>
      <div class="wablast-item" data-to="/side/template" style="display:flex;align-items:center;gap:10px;padding:8px 10px;border-radius:8px;cursor:pointer;font-size:13px;margin-bottom:2px;">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg><span>Template</span>
      </div>
      <div class="wablast-item" data-to="/side/chatbot-autoreply" style="display:flex;align-items:center;gap:10px;padding:8px 10px;border-radius:8px;cursor:pointer;font-size:13px;margin-bottom:2px;">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="10" rx="2"/><circle cx="12" cy="5" r="2"/><path d="M12 7v4"/><line x1="8" y1="16" x2="8.01" y2="16"/><line x1="16" y1="16" x2="16.01" y2="16"/></svg><span>Auto Reply Bot</span>
      </div>
      <div class="wablast-item" data-to="/side" style="display:flex;align-items:center;gap:10px;padding:8px 10px;border-radius:8px;cursor:pointer;font-size:13px;margin-bottom:2px;">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg><span>Settings</span>
      </div>
      <div style="display:flex;flex-direction:column;gap:3px;padding:4px 0 2px 0;margin:4px 0;border-top:1px solid rgba(0,0,0,0.06);border-bottom:1px solid rgba(0,0,0,0.06);">
        <div id="wablast-qm-eco-title" style="font-size:9.5px;font-weight:700;color:#64748b;letter-spacing:0.5px;padding:2px 10px;">TOOLS & EKOSISTEM</div>
        <div class="wablast-item" data-external="https://wablast.mikro.co.id/" style="display:flex;align-items:center;gap:10px;padding:6px 10px;border-radius:8px;cursor:pointer;font-size:12px;font-weight:600;color:#00a884;background:rgba(0,168,132,0.08);">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg><span>Web Dashboard (Advanced) ↗</span>
        </div>
        <div class="wablast-item" data-external="https://wacontact.mikro.co.id/" style="display:flex;align-items:center;gap:10px;padding:6px 10px;border-radius:8px;cursor:pointer;font-size:12px;color:#64748b;">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg><span id="wablast-qm-wasaver-label">WA Saver (Scrap Kontak) ↗</span>
        </div>
      </div>
      <div id="wablast-toggle-drawer-btn" style="text-align:center;padding:7px;font-size:11px;font-weight:600;cursor:pointer;margin-top:4px;border-radius:6px;">
        Tutup / Buka Panel
      </div>
    </div>`;
  document.body.appendChild(root);

  function applyQuickMenuLang(lang) {
    const isEn = lang === "en";
    const eco = document.getElementById("wablast-qm-eco-title");
    if (eco) eco.textContent = isEn ? "TOOLS & ECOSYSTEM" : "TOOLS & EKOSISTEM";
    const wasaver = document.getElementById("wablast-qm-wasaver-label");
    if (wasaver) wasaver.textContent = isEn ? "WA Saver (Contact Scraper) ↗" : "WA Saver (Scrap Kontak) ↗";
    const tBtn = document.getElementById("wablast-toggle-drawer-btn");
    if (tBtn) tBtn.textContent = isEn ? "Open / Close Panel" : "Tutup / Buka Panel";
    const fabEl = document.getElementById("wablast-fab");
    if (fabEl) fabEl.title = isEn ? "WA Blast - Drag to move / Click for menu" : "WA Blast - Geser untuk pindah / Klik untuk menu";
  }
  try {
    if (typeof chrome !== "undefined" && chrome.storage && chrome.storage.local) {
      chrome.storage.local.get("wablast_ext_lang", r => {
        if (r && r.wablast_ext_lang) applyQuickMenuLang(r.wablast_ext_lang);
      });
      chrome.storage.onChanged.addListener((changes, area) => {
        if (area === "local" && changes.wablast_ext_lang) {
          applyQuickMenuLang(changes.wablast_ext_lang.newValue);
        }
      });
    }
  } catch (e) {}

  const fab=document.getElementById("wablast-fab");
  const menu=document.getElementById("wablast-quick-menu");
  const closeMenu=document.getElementById("wablast-close-menu");
  const toggleBtn=document.getElementById("wablast-toggle-drawer-btn");
  const menuHeader=document.getElementById("wablast-menu-header");

  function applyMenuTheme(theme) {
    const isDark = theme === "dark";
    if (isDark) {
      menu.style.background = "#111b21";
      menu.style.border = "1px solid rgba(0,168,132,0.35)";
      menu.style.boxShadow = "0 12px 36px rgba(0,0,0,0.75)";
      menu.style.color = "#e9edef";
      menuHeader.style.borderBottom = "1px solid rgba(255,255,255,0.08)";
      closeMenu.style.color = "#8696a0";
      toggleBtn.style.color = "#8696a0";
      toggleBtn.style.borderTop = "1px solid rgba(255,255,255,0.08)";
      root.querySelectorAll(".wablast-item").forEach(item => {
        const isBlast = item.getAttribute("data-to") === "/side/blast";
        item.style.color = isBlast ? "#00a884" : "#d1d7db";
        item.style.background = isBlast ? "rgba(0,168,132,0.12)" : "transparent";
      });
    } else {
      menu.style.background = "#ffffff";
      menu.style.border = "1px solid #e2e8f0";
      menu.style.boxShadow = "0 14px 34px -4px rgba(0,0,0,0.12), 0 4px 12px -2px rgba(0,0,0,0.06)";
      menu.style.color = "#0f172a";
      menuHeader.style.borderBottom = "1px solid #f1f5f9";
      closeMenu.style.color = "#64748b";
      toggleBtn.style.color = "#64748b";
      toggleBtn.style.borderTop = "1px solid #f1f5f9";
      root.querySelectorAll(".wablast-item").forEach(item => {
        const isBlast = item.getAttribute("data-to") === "/side/blast";
        item.style.color = isBlast ? "#00a884" : "#334155";
        item.style.background = isBlast ? "rgba(0,168,132,0.1)" : "transparent";
      });
    }
  }

  applyMenuTheme(currentTheme);

  window.addEventListener("message", e => {
    if (e.data && e.data.event === "WABLAST_SET_THEME") {
      try {
        localStorage.setItem("wablast_theme", e.data.theme);
      } catch(err) {}
      applyMenuTheme(e.data.theme);
    }
  });

  repositionFab();

  function positionMenu(){
    const r=fab.getBoundingClientRect();
    let mLeft=r.left-234;
    if(mLeft<10)mLeft=r.right+10;
    let mTop=r.top-360;
    if(mTop<10)mTop=10;
    if(mTop+390>window.innerHeight)mTop=Math.max(10,window.innerHeight-400);
    menu.style.left=mLeft+"px";
    menu.style.top=mTop+"px";
  }

  function toggleMenu(){
    if(menu.style.display==="block"){
      menu.style.display="none";
    }else{
      positionMenu();
      menu.style.display="block";
    }
  }

  closeMenu.addEventListener("click",()=>{menu.style.display="none"});

  toggleBtn.addEventListener("click",()=>{
    menu.style.display="none";
    let d=document.getElementById("wablast");
    let isVis=d&&(d.style.opacity==="1"||d.style.visibility==="visible");
    Gt({visible:!isVis,to:"/side"});
  });

  root.querySelectorAll(".wablast-item").forEach(item=>{
    item.addEventListener("mouseenter",()=>{
      item.style.background="rgba(0,168,132,0.15)";
      item.style.color="#00a884";
    });
    item.addEventListener("mouseleave",()=>{
      let isDark = (localStorage.getItem("wablast_theme") || "light") === "dark";
      const isBlast = item.getAttribute("data-to") === "/side/blast";
      item.style.background = isBlast ? "rgba(0,168,132,0.1)" : "transparent";
      item.style.color = isBlast ? "#00a884" : (isDark ? "#d1d7db" : "#334155");
    });
    item.addEventListener("click",()=>{
      const extUrl = item.getAttribute("data-external") || (item.getAttribute("data-to") === "/side/contact" ? "https://wacontact.mikro.co.id/" : null);
      if (extUrl) {
        menu.style.display = "none";
        window.open(extUrl, "_blank");
        return;
      }
      const target=item.getAttribute("data-to");
      menu.style.display="none";
      Gt({visible:!0,to:target});
    });
  });

  let isDragging=!1,hasMoved=!1,startX=0,startY=0,origX=0,origY=0;

  fab.addEventListener("pointerdown",e=>{
    if(e.button!==0)return;
    isDragging=!0;
    hasMoved=!1;
    startX=e.clientX;
    startY=e.clientY;
    const r=fab.getBoundingClientRect();
    origX=r.left;
    origY=r.top;
    fab.style.right="auto";
    fab.style.bottom="auto";
    fab.style.left=origX+"px";
    fab.style.top=origY+"px";
    fab.setPointerCapture(e.pointerId);
    fab.style.cursor="grabbing";
    fab.style.transform="scale(0.95)";
  });

  fab.addEventListener("pointermove",e=>{
    if(!isDragging)return;
    const dx=e.clientX-startX,dy=e.clientY-startY;
    if(Math.abs(dx)>4||Math.abs(dy)>4){
      hasMoved=!0;
      menu.style.display="none";
    }
    let sidebar=document.getElementById("wablast");
    let isSidebarOpen=sidebar&&(sidebar.style.visibility==="visible"&&sidebar.style.opacity!=="0");
    let maxAllowedX=Math.max(10,window.innerWidth-68-(isSidebarOpen?Math.min(Bt,window.innerWidth):0));
    let nX=Math.max(10,Math.min(maxAllowedX,origX+dx));
    let nY=Math.max(10,Math.min(window.innerHeight-68,origY+dy));
    fab.style.left=nX+"px";
    fab.style.top=nY+"px";
  });

  fab.addEventListener("pointerup",e=>{
    if(!isDragging)return;
    isDragging=!1;
    fab.releasePointerCapture(e.pointerId);
    fab.style.cursor="grab";
    fab.style.transform="";
    if(hasMoved){
      const r=fab.getBoundingClientRect();
      if(window.innerWidth-r.right<60&&window.innerHeight-r.bottom<60){
        try{localStorage.removeItem("wablast_fab_pos");}catch(err){}
        repositionFab();
      }else{
        try{localStorage.setItem("wablast_fab_pos",JSON.stringify({x:r.left,y:r.top}))}catch(err){}
        repositionFab();
      }
    }else{
      toggleMenu();
    }
  });

  fab.addEventListener("dblclick",()=>{
    try{localStorage.removeItem("wablast_fab_pos");}catch(err){}
    repositionFab();
  });

  document.addEventListener("pointerdown",e=>{
    if(menu.style.display==="block"&&!root.contains(e.target)){
      menu.style.display="none";
    }
  });
}
function ensureBackdrop(){
  let backdrop=document.getElementById("wablast-backdrop");
  if(backdrop){backdrop.remove();}
  return null;
}

function Ft(t=!1){
  var c;
  let e=document.getElementById("wablast");
  if(e&&!t){mountFloatingWidget();return e;}
  if(e&&t){
    let d=document.getElementById("wablast-menu"),u=document.getElementById("wablast"),b=document.getElementById("wablast-backdrop");
    d==null||d.remove();u==null||u.remove();b==null||b.remove();(c=document.getElementById("wablast-alive"))==null||c.remove();
  }
  let legacyMenu=document.getElementById("wablast-menu");
  legacyMenu==null||legacyMenu.remove();

  let o=document.createElement("iframe");
  o.id="wablast";
  o.src=chrome.runtime.getURL("www/index.html#/side");
  o.style.cssText="position:fixed;top:0px;right:0px;width:380px;height:100vh;border:none;border-left:1px solid rgba(0,168,132,0.25);box-shadow:-5px 0 25px rgba(0,0,0,0.15);z-index:99999;display:block;opacity:0;pointer-events:none;transform:translateX(100%);transition:transform 0.25s cubic-bezier(0.16,1,0.3,1),opacity 0.2s ease;overflow:hidden;background:#f8fafc;";
  o.allow="clipboard-read; clipboard-write";
  document.body.appendChild(o);

  mountFloatingWidget();
  return o;
}

function Gt(t={}){
  let{visible:e,to:n}=t,o=Ft();
  if(e===undefined){
    let isVis=o.style.visibility==="visible"&&o.style.opacity!=="0";
    e=!isVis;
  }
  if(e&&n){
    let targetHash=n.startsWith("/")?n:"/"+n;
    let targetUrl=chrome.runtime.getURL("www/index.html#"+targetHash);
    if(o.src!==targetUrl){o.src=targetUrl;}
    try {
      if(o.contentWindow){
        o.contentWindow.postMessage({event:"WABLAST_NAVIGATE",route:targetHash},"*");
      }
    } catch(err){}
  }
  if(e){
    o.style.visibility="visible";
    o.style.opacity="1";
    o.style.pointerEvents="auto";
    o.style.transform="translateX(0)";
  }else{
    o.style.opacity="0";
    o.style.pointerEvents="none";
    o.style.transform="translateX(100%)";
    setTimeout(()=>{if(o&&o.style.opacity==="0")o.style.visibility="hidden";},250);
  }
  let menu=document.getElementById("wablast-quick-menu");
  if(menu&&e){menu.style.display="none";}
  de();
  repositionFab();
  return e&&ce({event:Pt,payload:{message:n||""},background:!0}),!0;
}
function Kt(){
  if(document.URL!==Ie)return;
  let t="chrome-extension://"+chrome.runtime.id;
  location.ancestorOrigins.contains(t)||Ft(!0);
}function jt(t){let e=document.getElementById("wablast-bottom");return e.style.visibility=t?"visible":"hidden",de(),!0}function zt(){if(document.URL!==Ie)return;let t="chrome-extension://"+chrome.runtime.id;if(location.ancestorOrigins.contains(t))return;let e=document.getElementById("wablast-bottom");e==null||e.remove();let n=document.createElement("iframe");n.id="wablast-bottom",n.src=chrome.runtime.getURL("www/index.html#/bottom"),n.style.cssText="position:fixed;left:0px;bottom:0px;display:block;z-index:1000;border-style:none;",n.style.height=Ne+"px",n.style.width=window.innerWidth-ke+"px",n.allow="clipboard-read; clipboard-write",document.body.appendChild(n);let o=document.getElementById("app")||document.getElementById("whatsapp-web");o&&(o.style.height=window.innerHeight-Ne+"px")}function $t(t=!1){let e=document.getElementById("wablast-popup");return e.style.visibility=t?"visible":"hidden",de(),!0}function Vt(){if(document.URL!==Ie)return;let t="chrome-extension://"+chrome.runtime.id;if(location.ancestorOrigins.contains(t))return;let e=document.getElementById("wablast-popup");e==null||e.remove();let n=document.createElement("iframe");n.id="wablast-popup",n.allow="clipboard-read; clipboard-write",n.src=chrome.runtime.getURL("www/index.html#/popup"),n.style.cssText="position:fixed;top:50%;left:50%;display:block;z-index:1000;background-color:white;",n.style.visibility="hidden",document.body.appendChild(n)}function de(){repositionFab();let t=document.getElementById("app")||document.getElementById("whatsapp-web"),e=document.getElementById("wablast");if(document.URL!==Ie||!t||!e)return;let n=document.getElementById("wablast-bottom"),o=document.getElementById("wablast-popup"),s=e.style.visibility==="visible"&&e.style.opacity!=="0",c=n&&n.style.visibility==="visible",d=s?Bt:0,u=c?Ne:0;if(n){n.style.width=window.innerWidth-d+"px";n.style.height=(c?Ne:0)+"px";}t.style.width=window.innerWidth-d+"px";t.style.height=window.innerHeight-u+"px";if(o){let E=window.innerWidth*.8-d,w=window.innerHeight*.9-u;o.style.height=`${w}px`;o.style.width=`${E}px`;o.style.marginTop=`-${w/2}px`;o.style.marginLeft=`-${E/2}px`;}}var Fn={PROFILE_PHONE_UNAVAILABLE:"identity",PREMIUM_REQUIRED:"entitlement",PREMIUM_VERIFICATION_FAILED:"entitlement",ENTITLEMENT_PUBLISH_FAILED:"entitlement",PREMIUM_BRIDGE_TIMEOUT:"bridge",PAGE_BRIDGE_FAILED:"bridge",WA_TAB_AMBIGUOUS:"bridge",WA_TAB_UNAVAILABLE:"bridge",PAGE_BRIDGE_TIMEOUT:"bridge",PAGE_BRIDGE_DISCONNECTED:"bridge",INPUT_INVALID:"input",WA_NOT_READY:"initialization",WA_SESSION_UNPAIRED:"initialization",WA_SESSION_CONFLICT:"initialization",WA_ACCOUNT_BLOCKED:"initialization",WA_PROXY_BLOCKED:"initialization",WA_VERSION_UNSUPPORTED:"initialization",WA_API_UNAVAILABLE:"initialization",RECIPIENT_LOOKUP_FAILED:"recipient_lookup",RECIPIENT_NOT_FOUND:"recipient_lookup",CHAT_RESOLVE_FAILED:"chat_resolution",GROUP_ADMINS_ONLY:"chat_resolution",MEDIA_SEND_FAILED:"media",MEDIA_FETCH_FAILED:"media_fetch",MEDIA_ACCESS_DENIED:"media_fetch",MEDIA_ASSET_NOT_FOUND:"media_fetch",MEDIA_FETCH_RATE_LIMITED:"media_fetch",MEDIA_SOURCE_UNAVAILABLE:"media_fetch",MEDIA_FETCH_TIMEOUT:"media_fetch",MEDIA_READ_FAILED:"media_fetch",MEDIA_PREPARE_FAILED:"media",MEDIA_UPLOAD_FAILED:"media",MESSAGE_SEND_FAILED:"send",WA_ACK_ERROR:"ack",WA_SEND_RESULT_ERROR:"send",SEND_OUTCOME_UNKNOWN:"send",SEND_LATE_SETTLED:"send",SEND_ACK_OBSERVED:"ack",CHAT_SEND_PENDING:"execution",UNCONFIRMED_SENDS_LIMIT:"execution",EXECUTION_INTERRUPTED:"execution",EXECUTION_BUSY:"execution",BATCH_ABORTED:"execution",USER_CANCELLED:"execution"},Gn=["unobserved","native_send","media_prepare","media_upload","local_message","send_result","fallback_send","send_settled","bridge_result"],Kn=["lt50","50-256","257-1024","gt1024"],jn=["not_ready","invalid_id","type_mismatch","not_registered","not_created","id_mismatch","exception","timeout"],zn=["no_receiver","port_closed","tab_gone","frame_removed","context_invalidated","other"];var $n=["api_unavailable","missing_filehash","missing_media_entry","type_error","range_error","invalid_data","abort","quota","dom_other","error","non_error"];var Vn=["socket","store_missing","wwebjs_missing"],Yn=["pn","group_digits","group_dash","g.us","lid","other"];var qn=["c.us","lid","g.us","newsletter","hosted","hosted.lid","bot","broadcast"],Xn=[...qn,"other","none"];var Qn=["user","group","phone","import","unsaved","unknown","story","none"],Jn=["store","wwebjs","scan_id","scan_phone","synthesized"],Zn=["id","is_group","is_group_fn","getter","none"],er=["lt100k","100k-1m","1m-5m","5m-16m","16m-64m","gt64m"],tr=["image","video","audio","pdf","document","other"];function nr(t){let e=t==null?void 0:t.bridgeError;return zn.find(n=>n===e)}function Yt(t){if(!t||typeof t!="object")return;let e=t;if(typeof e.code!="string"||!Object.prototype.hasOwnProperty.call(Fn,e.code)||!["blast","preview","campaign","system"].includes(String(e.source)))return;let n={code:e.code,source:e.source};typeof e.runId=="string"&&/^run-[a-z0-9-]{8,80}$/i.test(e.runId)&&(n.runId=e.runId),Number.isInteger(e.recipientIndex)&&Number(e.recipientIndex)>=0&&Number(e.recipientIndex)<=1e6&&(n.recipientIndex=Number(e.recipientIndex)),typeof e.durationMs=="number"&&Number.isFinite(e.durationMs)&&e.durationMs>=0&&(n.durationMs=Math.min(Math.round(e.durationMs),864e5)),typeof e.waVersion=="string"&&/^\d+(?:\.\d+){1,5}(?:-beta)?$/.test(e.waVersion)&&e.waVersion.length<64&&(n.waVersion=e.waVersion),["text","image","file"].includes(String(e.mediaType))&&(n.mediaType=e.mediaType),["pn","lid","group"].includes(String(e.addressType))&&(n.addressType=e.addressType);let o=Yn.find(h=>h===e.recipientFormat);o&&(n.recipientFormat=o);let s=Jn.find(h=>h===e.contactSource);s&&(n.contactSource=s);let c=Qn.find(h=>h===e.contactType);c&&(n.contactType=c);let d=Xn.find(h=>h===e.chatIdKind);d&&(n.chatIdKind=d);let u=Zn.find(h=>h===e.groupSignal);u&&(n.groupSignal=u),typeof e.attemptId=="string"&&/^run-[a-z0-9-]{8,80}$/i.test(e.attemptId)&&(n.attemptId=e.attemptId),Gn.includes(e.lastStage)&&(n.lastStage=e.lastStage),Number.isInteger(e.lastAck)&&Number(e.lastAck)>=-1&&Number(e.lastAck)<=4&&(n.lastAck=Number(e.lastAck)),(e.unknownReason==="deadline"||e.unknownReason==="bridge_result_missing")&&(n.unknownReason=e.unknownReason);for(let h of["uploadMs","lastStageMs"]){let W=e[h];typeof W=="number"&&Number.isFinite(W)&&W>=0&&(n[h]=Math.min(Math.round(W),864e5))}for(let h of["socketState","sendResult"]){let W=e[h];typeof W=="string"&&/^[A-Z][A-Z_]{1,39}$/.test(W)&&(n[h]=W)}for(let h of["online","tabHidden","groupMember","groupAnnounce"]){let W=e[h];typeof W=="boolean"&&(n[h]=W)}let E=Kn.find(h=>h===e.groupSize);E&&(n.groupSize=E),(e.groupAddressing==="lid"||e.groupAddressing==="pn")&&(n.groupAddressing=e.groupAddressing);let w=jn.find(h=>h===e.chatResolveReason);w&&(n.chatResolveReason=w);let N=nr(e);N&&(n.bridgeError=N);let P=$n.find(h=>h===e.errorKind);P&&(n.errorKind=P);let $=er.find(h=>h===e.mediaSize);$&&(n.mediaSize=$);let ne=tr.find(h=>h===e.mimeFamily);ne&&(n.mimeFamily=ne),typeof e.waMediaType=="string"&&/^[a-z][a-z_]{1,19}$/.test(e.waMediaType)&&(n.waMediaType=e.waMediaType);let V=Vn.find(h=>h===e.readinessGap);return V&&(n.readinessGap=V),n}var Oe="wa-health",Qe="WABLAST_DOM_READY",Me={WA_STORE_INJECT_FAILED:"error",WA_MODULE_MISSING:"error",WA_STORE_EXPOSE_FAILED:"error",WA_CAPABILITY_MISSING:"error",WA_SCRIPT_ERROR:"error",WA_DOM_SCRIPT_NOT_LOADED:"error",WA_CSP_BLOCKED:"error",WA_LAYOUT_ANCHOR_MISSING:"warning"},qt=new Set(["WA_DOM_SCRIPT_NOT_LOADED","WA_CSP_BLOCKED","WA_LAYOUT_ANCHOR_MISSING"]),rr=300,ir=8e3,or=30,sr=300,ar=60,cr=120,ur=12,dr=/^[a-z][a-z0-9_]{0,39}$/,lr=/^[^\r\n]{1,300}$/,pr=/^\d+(?:\.\d+){1,5}(?:-beta)?$/;function fr(t){return typeof t=="string"&&Object.prototype.hasOwnProperty.call(Me,t)}var _r=/[\w.+@%\u2010-\u2015\u2212-]|\p{Nd}/u,hr=/[\p{Nd}\s().+/\u2010-\u2015\u2212\uFF08\uFF09\uFF0B\uFF0D\uFF0E\uFF0F-]/u;function Je(t,e){if(t.length<=e)return t;let n=t.slice(0,e),o=n.length;for(;o>0&&_r.test(n[o-1]);)o--;for(;o>0&&hr.test(n[o-1]);)o--;return o>0?n.slice(0,o):n}var Le=Je,mr=/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/gi;function Xt(t){return t.replace(mr,"<uuid>").replace(/[0-9a-f]{8,}/gi,e=>/[a-f]/i.test(e)?"<id>":e).replace(/\p{Nd}+/gu,"#")}function Er(t){if(!t||typeof t!="object"||Array.isArray(t))return;let e={},n=0;for(let[o,s]of Object.entries(t)){if(n>=or)break;if(!!dr.test(o)){if(typeof s=="string")e[o]=Le(s,sr);else if(typeof s=="number"&&Number.isFinite(s))e[o]=s;else if(typeof s=="boolean")e[o]=s;else if(Array.isArray(s))e[o]=s.filter(c=>typeof c=="string").slice(0,ar).map(c=>Le(c,cr));else continue;n++}}return n?e:void 0}function Pe(t){if(!t||typeof t!="object")return null;let e=t;if(e.kind!==Oe||!fr(e.code))return null;let n=e.code,o={kind:Oe,code:n,level:Me[n],message:typeof e.message=="string"&&e.message?Le(e.message,rr):n};typeof e.waVersion=="string"&&e.waVersion.length<64&&pr.test(e.waVersion)&&(o.waVersion=e.waVersion),typeof e.stack=="string"&&e.stack&&(o.stack=Le(e.stack,ir));let s=Er(e.details);if(s&&(o.details=s),Array.isArray(e.fingerprint)){let c=e.fingerprint.filter(d=>typeof d=="string"&&lr.test(d)).slice(0,ur);c.length&&(o.fingerprint=c)}return o}function Ue(t){let e={health_code:t.code};return t.waVersion&&(e.wa_version=t.waVersion),{tags:e,fingerprint:t.fingerprint?[Oe,t.code,...t.fingerprint]:void 0}}function et(t){ce({event:Se,payload:{message:t.detail},background:!0})}function tt(t){ce({event:Te,payload:{message:t.detail},background:!0})}function nt(t){ce({event:ye,payload:{message:t.detail},background:!0})}function rt(t){ce({event:ve,payload:{message:t.detail},background:!0})}function it(t){let e=t;!e.detail||ce({event:we,payload:{message:e.detail}})}function ot(t){let e=t,{feature:n,requestId:o}=e.detail||{};!n||!o||chrome.runtime.sendMessage({event:he,payload:{feature:n}},s=>{let c=chrome.runtime.lastError?!1:s===!0;window.dispatchEvent(new CustomEvent(`${he}:${o}`,{detail:c}))})}var Ze={health:20,error:30,windowMs:60*6e4,maxKeys:200},te={windowStart:-1/0,health:0,error:0,seen:new Set};function gr(t,e){let n=t?`h|${t.code}|${(t.fingerprint||[t.message]).join("|")}`:`e|${String((e==null?void 0:e.message)||"").slice(0,300)}`;return Xt(n)}function Ar(t,e,n=Date.now()){return(n-te.windowStart>=Ze.windowMs||n<te.windowStart)&&(te.windowStart=n,te.health=0,te.error=0,te.seen.clear()),te.seen.has(e)||te[t]>=Ze[t]?!1:(te[t]++,te.seen.size<Ze.maxKeys&&te.seen.add(e),!0)}function Qt(t,e){return Je(typeof t=="string"?t:"",e)}function st(t){let e=t.detail,n=Pe(e),o=!n&&e instanceof Error?e:void 0;if(!(!n&&!o)&&!(n&&qt.has(n.code))&&!!Ar(n?"health":"error",gr(n,o))){if(n){ae("dom",n.level,n.message,n.stack,n.details,Ue(n));return}ae("dom","error",Qt(o==null?void 0:o.message,1e3),Qt(o==null?void 0:o.stack,8e3))}}function at(t){let n=Yt(t.detail);n&&ce({event:Re,payload:n})}function Jt(t=window){let e=new Set,n=!1;function o(c,d){return n?Promise.resolve(void 0):new Promise(u=>{var V,h;let E=((h=(V=globalThis.crypto)==null?void 0:V.randomUUID)==null?void 0:h.call(V))||`${Date.now()}-${Math.random()}`,w=`CONTENT_EVENT:${c}:${E}`,N;function P(W){clearTimeout(N),t.removeEventListener(w,ne),e.delete($),u(W)}function $(){P()}function ne(W){P(W.detail)}e.add($),t.addEventListener(w,ne),[qe,Xe].includes(c)||(N=setTimeout($,c===Ye?12e4:3e4)),t.dispatchEvent(new CustomEvent("DOM_EVENT",{detail:{event:c,payload:d,requestId:E}}))})}function s(){n=!0;for(let c of e)c()}return{request:o,dispose:s}}var Sr=6e4,Tr=6e4;function ct(t,e,n,o){let s=Pe({kind:Oe,code:t,level:Me[t],message:e,details:n,fingerprint:o});!s||ae("content",s.level,s.message,void 0,s.details,Ue(s))}function yr(t){try{return new URL(t).pathname}catch{return""}}function Zt(){let t=`chrome-extension://${chrome.runtime.id}`,e=!1,n="",o=new Set,s=()=>{e=!0},c=E=>{if(!E.isTrusted)return;let w=String(E.blockedURI||"");if(!(w==="chrome-extension"||w.startsWith(t))||E.disposition!=="enforce")return;let P=E.effectiveDirective||E.violatedDirective||"unknown";n=P,!o.has(P)&&(o.add(P),ct("WA_CSP_BLOCKED",`WA Web CSP blocked extension resource (${P})`,{directive:P,blocked_path:yr(w)},[P]))};window.addEventListener(Qe,s),document.addEventListener("securitypolicyviolation",c);let d=setTimeout(()=>{e||ct("WA_DOM_SCRIPT_NOT_LOADED","dom.js did not signal ready within 60s",{ready_state:document.readyState,csp_directive:n,script_tag_present:!!document.querySelector(`script[src^="${t}"]`)},["timeout"])},Sr),u=setTimeout(()=>{var w;if(document.getElementById("app")||document.getElementById("whatsapp-web"))return;let E=Array.from(((w=document.body)==null?void 0:w.children)||[]);ct("WA_LAYOUT_ANCHOR_MISSING","WA root element #app / #whatsapp-web not found",{body_children:E.length,body_children_with_id:E.filter(N=>N.id&&!N.id.startsWith("wablast")).length},["app-root"])},Tr);return()=>{clearTimeout(d),clearTimeout(u),window.removeEventListener(Qe,s),document.removeEventListener("securitypolicyviolation",c)}}var tn,dt="destructor-"+((tn=chrome==null?void 0:chrome.runtime)==null?void 0:tn.id),nn=Jt(),We,He;function vr(t){return typeof t=="object"&&t!==null&&"then"in t&&typeof t.then=="function"}function le(){try{return window.top===window.self&&location.hostname==="web.whatsapp.com"}catch{return!1}}var en={GRAB_PHONES:Ht,SHOW_DRAWER:Gt,SHOW_BOTTOM:jt,SHOW_MAIN:$t},wr=new Set(["GRAB_PHONES"]),br=2e4,ut;function Be(){clearInterval(ut),ut=void 0}function Rr(){Be(),ut=setInterval(()=>{var t;if(!((t=chrome==null?void 0:chrome.runtime)!=null&&t.id))return Be();try{chrome.runtime.sendMessage({event:Mt},()=>void chrome.runtime.lastError)}catch{Be()}},br)}function rn(){Be(),He==null||He(),nn.dispose(),chrome.runtime.onMessage.removeListener(on),window.dispatchEvent(new CustomEvent("DESTRUCT")),window.removeEventListener(dt,rn),window.removeEventListener(Se,et),window.removeEventListener(Te,tt),window.removeEventListener(ye,nt),window.removeEventListener(ve,rt),window.removeEventListener(we,it),window.removeEventListener(he,ot),window.removeEventListener(be,st),window.removeEventListener(Re,at),window.removeEventListener("resize",de),We==null||We.removeAllListeners()}window.dispatchEvent(new CustomEvent(dt));window.addEventListener(dt,rn);window.addEventListener("message",e=>{if(e.data&&e.data.event==="WABLAST_CLOSE_DRAWER")Gt({visible:!1});});function Ir(t){if(t.event===Ae&&!le()){let e=t.payload;return Promise.resolve({reply:((e==null?void 0:e.message)||"")+" too"})}return nn.request(t.event,t.payload)}function on(t,e,n){let{event:o,payload:s}=t;if(o==="GET_DRAWER_STATUS"){let sidebar=document.getElementById("wablast");let isOpen=sidebar&&sidebar.style.visibility==="visible"&&sidebar.style.opacity!=="0";let curSrc=sidebar?(sidebar.src||""):"";let curHash=curSrc.includes("#")?curSrc.split("#")[1]:"/side/blast";return n({open:!!isOpen,route:curHash}),!0;}if(o in en){let c=en[o],d=c(s);return vr(d)?d.then(u=>n(u),()=>n(void 0)):n(d),!0;}if(o&&o!==Ae&&!wr.has(o)&&!le()||!o)return!1;return Ut.indexOf(o)>-1?(Ir({event:o,payload:s}).then(c=>n(c),()=>n(void 0)),!0):!1}chrome.runtime.onMessage.addListener(on);function kr(){window.addEventListener(Se,et),window.addEventListener(Te,tt),window.addEventListener(ye,nt),window.addEventListener(ve,rt),window.addEventListener(we,it),window.addEventListener(be,st),window.addEventListener(Re,at),window.addEventListener(he,ot),window.addEventListener("resize",de)}var sn=t=>{We=t,t.removeAllListeners()};if(le()){kr(),Kt(),zt(),Vt(),de(),Rr();try{He=Zt()}catch{}}window.addEventListener("error",t=>{if(!le()||!t.error||/ResizeObserver loop/i.test(String(t.message||"")))return;let e=t.error||new Error(t.message);ae("content","error",e.message,e instanceof Error?e.stack:void 0)});window.addEventListener("unhandledrejection",t=>{if(!le())return;let e=t.reason instanceof Error?t.reason:new Error(String(t.reason));ae("content","error",e.message,e.stack)});window.SENTRY_CONTENT_TEST_CAPTURE=(t="Content test capture")=>{!le()||ae("content","info",t)};window.SENTRY_CONTENT_TEST_THROW=(t="Content test throw")=>{throw le()?new Error(t):new Error("Invalid context for test throw")};var lt=chrome.runtime.connect({name:"contentScript"}),an=!1;lt.onDisconnect.addListener(()=>{an=!0});var cn=new ge({listen(t){lt.onMessage.addListener(t)},send(t){an||(lt.postMessage(t),window.postMessage({...t,from:"bex-content-script"},"*"))}});function Or(t){let e=document.createElement("script");e.src=t,e.onload=function(){this.remove()},(document.head||document.documentElement).appendChild(e)}document instanceof HTMLDocument&&Or(chrome.runtime.getURL("dom.js"));Nt(cn,"bex-dom");sn(cn);})();
/* @license
Papa Parse
v5.5.3
https://github.com/mholt/PapaParse
License: MIT
*/

// WABLAST_AUTO_MOUNT
if(typeof mountFloatingWidget==="function"){
  setTimeout(mountFloatingWidget, 1000);
  setInterval(mountFloatingWidget, 4000);
}
try {
  if(typeof chrome!=="undefined"&&chrome.storage&&chrome.storage.local){
    chrome.storage.local.get("wablast_pending_route",function(res){
      if(res&&res.wablast_pending_route){
        let pr=res.wablast_pending_route;
        chrome.storage.local.remove("wablast_pending_route");
        setTimeout(function(){Gt({visible:!0,to:pr});},1200);
      }
    });
    if(chrome.storage.onChanged){
      chrome.storage.onChanged.addListener((changes, area)=>{
        if(area==="local"&&changes.wablast_drawer_command&&changes.wablast_drawer_command.newValue){
          const cmd=changes.wablast_drawer_command.newValue;
          if(cmd.toggle){
            Gt({});
          } else {
            Gt({visible:cmd.visible!==false,to:cmd.to});
          }
        }
      });
    }
  }
}catch(e){}

window.addEventListener("message",e=>{
  if(e.data&&e.data.event==="LOGOUT_WHATSAPP"){
    try{
      window.dispatchEvent(new CustomEvent("DOM_EVENT",{
        detail:{event:"LOGOUT_WHATSAPP",payload:{},requestId:"logout-"+Date.now()}
      }));
    }catch(err){}
    setTimeout(()=>{
      location.reload();
    },500);
  }
});
window.addEventListener("resize", repositionFab);

// WABLAST_ESCAPE_LISTENER
window.addEventListener("keydown",function(e){if(e.key==="Escape"){let o=document.getElementById("wablast");if(o&&(o.style.opacity==="1"||o.style.visibility==="visible"))Gt({visible:!1});}});
