"use strict";
const assert = require('node:assert/strict'), fs = require('node:fs'), path = require('node:path'), vm = require('node:vm');
const root = path.resolve(__dirname, '../..');
const load = (context, file) => vm.runInContext(fs.readFileSync(path.join(root, file), 'utf8').replace(/^import .*;\r?\n/gm, ''), context, {filename:file});
function domHelpers(context) { const dom=context.window.TinyCat.dom; load(context,'App/Core/Ui/assets/runtime/dom-scope.js'); Object.assign(context.window.TinyCat.dom,dom); }

function lifecycle() {
  const calls = {hydrate:0, editorDispose:0, imageDispose:0, mediaDispose:0}, editor = {};
  const T = {dom:{all: selector => selector === '[data-status-editor]' ? [editor] : []}, navigation:{register() {}}, lists:{register() {}}, publishing:{controllers:{
    media:{initStatusVideoRoot() {}, initStatusLinkImageRoot() {}, initStatusImageRoot() {}, dispose() {calls.mediaDispose++;}, disposeImages() {calls.imageDispose++;}},
    translation:{hydrate() {}, dispose() {}}, editor:{hydrate() {calls.hydrate++;}, hideSuggestions() {calls.editorDispose++;}}
  }}, status:{result() {}, navigation:{}, controllers:{feed:{initStatusFeedLazy() {}, dispose() {}},actions:{prepareForms() {}},comments:{}}}};
  const context = vm.createContext({window:{TinyCat:T,clearTimeout,setTimeout},document:{}});
  domHelpers(context);
  for (const file of ['App/Core/Ui/assets/runtime/lifecycle.js','App/Core/Ui/assets/runtime/modules.js','App/Modules/Social/assets/content/presentation.js','App/Modules/Social/assets/content/editor-entry.js','App/Modules/Social/assets/content/index.js','App/Modules/Social/assets/status/index.js']) load(context,file);
  T.modules.hydrate({}); T.modules.dispose({});
  assert.deepEqual(calls,{hydrate:1,editorDispose:1,imageDispose:1,mediaDispose:1},'Each shared capability has exactly one lifecycle owner');
}
async function avatar(outcome, pendingReader = false) {
  let resolve, reject, replacements = 0, toasts = 0, reader;
  const input = {files:[{type:'image/png'}],value:'selected',addEventListener(name,fn) {this[name]=fn;},removeEventListener() {}};
  const preview = {getAttribute() {return '';},addEventListener() {},removeAttribute() {},src:'original'};
  const node = {dataset:{},isConnected:true,closest() {return null;},matches:selector => selector === '[data-avatar-upload]'};
  const T = {accounts:{},dom:{find:selector => selector === '[data-avatar-upload-input]' ? input : selector === '[data-avatar-upload-preview]' ? preview : null,all:(_selector,scope) => scope === node ? [] : [node]},
    images:{prepare:() => pendingReader ? Promise.resolve({}) : new Promise((yes,no) => {resolve=yes;reject=no;}),replace() {replacements++;}},toasts:{show() {toasts++;}},i18n:{t:key=>key}};
  class Reader {constructor() {reader=this;this.events={};} addEventListener(name,fn) {this.events[name]=fn;} readAsDataURL() {} abort() {this.aborted=true;}}
  const context = vm.createContext({window:{TinyCat:T,clearTimeout,setTimeout},FileReader:Reader});
  domHelpers(context); const images=T.images; T.lifecycle={register(){}}; load(context,'App/Core/Ui/assets/image-uploads.js'); load(context,'App/Core/Ui/assets/image-selection.js'); Object.assign(T.images,images); load(context,'App/Core/Identity/assets/avatar-editor.js'); T.accounts.avatarUpload.hydrate({});
  const pending = input.change(); if (pendingReader) await pending;
  T.accounts.avatarUpload.dispose(node); node.isConnected=false;
  if (pendingReader) {
    assert.equal(reader.aborted,true,'Disposing avatar aborts the active FileReader');
    reader.result='late-data'; reader.events.load(); assert.notEqual(preview.src,'late-data');
  } else {
    if (outcome === 'success') resolve({}); else reject(new Error('failed'));
    await pending; assert.equal(replacements,0,'A disposed avatar cannot replace an upload'); assert.equal(toasts,0,'A disposed avatar cannot emit late errors');
  }
}
async function composer(outcome) {
  let resolve, reject, replacements=0, toasts=0;
  const input={files:[{type:'image/png'}],value:'selected',dataset:{},addEventListener(name,fn) {this[name]=fn;},removeEventListener() {}};
  const preview={getAttribute:()=>'',addEventListener() {}};
  const node={dataset:{},isConnected:true,closest:()=>null,matches:s=>s==='[data-status-image]'};
  const T={dom:{find:s=>s==='[data-status-image-input]'?input:s==='[data-status-image-preview]'?preview:null,all:()=>[]},publishing:{controllers:{}},navigation:{},
    images:{prepare:()=>new Promise((yes,no)=>{resolve=yes;reject=no;}),replace(){replacements++;}},toasts:{show(){toasts++;}},i18n:{t:k=>k}};
  const context=vm.createContext({window:{TinyCat:T,clearTimeout,setTimeout}}); domHelpers(context); const images=T.images; T.lifecycle={register(){}}; load(context,'App/Core/Ui/assets/image-uploads.js'); load(context,'App/Core/Ui/assets/image-selection.js'); Object.assign(T.images,images); load(context,'App/Modules/Social/assets/content/media.js');
  const media=T.publishing.controllers.media; media.initStatusImageRoot(node); const pending=input.change(); media.disposeImages(node); node.isConnected=false;
  if(outcome==='success') resolve({}); else reject(new Error('failed'));
  await pending; assert.equal(replacements,0); assert.equal(toasts,0);
}
async function upload(outcome) {
  let resolve,reject,replacements=0,toasts=0,service;
  const input={dataset:{clientImageMaxDimension:'100',clientImageMaxBytes:'1000'},files:[{type:'image/png',size:10}],isConnected:true,form:null,addEventListener(name,fn){this[name]=fn;},matches:s=>s==='[data-client-image-input]'};
  class Transfer {constructor(){this.items={add(){replacements++;}};this.files=[];}}
  const T={dom:{all:(_s,scope)=>scope===input?[]:[input]},lifecycle:{register(_name,value){service=value;}},toasts:{show(){toasts++;}},i18n:{t:k=>k}};
  const document={createElement:()=>({getContext:()=>({drawImage(){}}),toBlob:fn=>fn({size:1,type:'image/webp'})})};
  const context=vm.createContext({window:{TinyCat:T,DataTransfer:Transfer,createImageBitmap:()=>new Promise((yes,no)=>{resolve=yes;reject=no;})},document,DataTransfer:Transfer,File:class {}});
  domHelpers(context); load(context,'App/Core/Ui/assets/form-requests.js');
  load(context,'App/Core/Ui/assets/image-uploads.js'); load(context,'App/Core/Ui/assets/image-selection.js'); service.hydrate({}); const pending=input.change(); service.dispose(input);input.isConnected=false;
  if(outcome==='success') resolve({width:1,height:1,close(){}});
  else {reject(new Error('failed'));await Promise.resolve();reject(new Error('retry failed'));}
  await pending; assert.equal(replacements,0);assert.equal(toasts,0);
}
async function selectionRaces() {
  const pending=[], readers=[], rendered=[], failures=[], replacements=[];
  const input={files:[],addEventListener(name,fn){this[name]=fn;},removeEventListener(){}};
  const T={dom:{},lifecycle:{register(){}}};
  class Reader { constructor(){this.events={};readers.push(this);} addEventListener(name,fn){this.events[name]=fn;} readAsDataURL(){} abort(){this.aborted=true;} }
  const context=vm.createContext({window:{TinyCat:T},FileReader:Reader});
  load(context,'App/Core/Ui/assets/image-uploads.js'); load(context,'App/Core/Ui/assets/image-selection.js');
  T.images.prepare=()=>new Promise((resolve,reject)=>pending.push({resolve,reject}));
  T.images.replace=(_input,file)=>replacements.push(file);
  const controller=T.images.selection(input,{isConnected:true},{empty(){},invalid(){},ready(){},preview:src=>rendered.push(src),previewError(){failures.push('reader');},error(){failures.push('prepare');}});
  const pick=()=>{input.files=[{type:'image/png'}];return input.change();};
  const first=pick(), second=pick(); pending[1].resolve('second'); await second; pending[0].resolve('first'); await first;
  assert.deepEqual(replacements,['second'],'Only the latest preparation can replace the selected file');
  const third=pick(); assert.equal(readers[0].aborted,true); readers[0].result='stale';readers[0].events.load();
  pending[2].resolve('third'); await third;readers[1].result='current';readers[1].events.load();assert.deepEqual(rendered,['current']);
  const reset=pick();controller.cancel();pending[3].resolve('reset');await reset;
  const removed=pick();controller.cancel();pending[4].reject(Error('removed'));await removed;
  const disposed=pick();controller.dispose();pending[5].reject(Error('disposed'));await disposed;
  assert.deepEqual(replacements,['second','third']);assert.deepEqual(failures,[],'Cancelled, removed and disposed selections cannot emit late failures');
}
async function avatarLocks() {
  const save={disabled:true,setAttribute(){}}, pending=[], form={id:'avatar-form',handlers:{},addEventListener(name,fn){this.handlers[name]=fn;},removeEventListener(){}};
  const input={files:[{type:'image/png'}],addEventListener(name,fn){this[name]=fn;},removeEventListener(){}};
  const preview={getAttribute(){return '';},addEventListener(){},removeAttribute(){}};
  const node={dataset:{},isConnected:true,matches:()=>true,closest:selector=>selector==='form'?form:selector==='.avatar-editor'?{}:null};
  const T={dom:{all:()=>[],find:selector=>selector==='[data-avatar-upload-input]'?input:selector==='[data-avatar-upload-preview]'?preview:selector==='[data-avatar-save]'?save:null},accounts:{},lifecycle:{register(){}}};
  const context=vm.createContext({window:{TinyCat:T,setTimeout,clearTimeout},FileReader:class{addEventListener(){}readAsDataURL(){}abort(){}}});
  domHelpers(context);load(context,'App/Core/Ui/assets/form-requests.js');load(context,'App/Core/Ui/assets/image-uploads.js');load(context,'App/Core/Ui/assets/image-selection.js');
  T.images.prepare=()=>{const release=T.forms.lock(input,[save],false);return new Promise(resolve=>pending.push(resolve)).finally(release);};T.images.replace=()=>{};
  load(context,'App/Core/Identity/assets/avatar-editor.js');T.accounts.avatarUpload.hydrate(node);assert.equal(save.disabled,true);
  const selection=input.change(), releaseRequest=T.forms.lock(form,[save],false);pending.shift()({});await selection;
  assert.equal(save.disabled,true,'Preparing an avatar does not unlock a concurrent form request');releaseRequest();assert.equal(save.disabled,false);
  const resetSelection=input.change();form.handlers.reset();pending.shift()({});await resetSelection;await new Promise(resolve=>setTimeout(resolve,0));
  assert.equal(save.disabled,true,'Reset invalidates an in-flight avatar selection and keeps Save unavailable');T.accounts.avatarUpload.dispose(node);
}
function faultIsolation() {
  const errors=[],calls=[],context=vm.createContext({window:{reportError:error=>errors.push(error.message)},document:{}});
  load(context,'App/Core/Ui/assets/runtime/lifecycle.js');load(context,'App/Core/Ui/assets/runtime/modules.js');
  const T=context.window.TinyCat;let attempts=0;
  T.modules.register('first',{init(){calls.push('first');},dispose(){calls.push('dispose-first');}});
  T.modules.register('retry',{init(){attempts++;if(attempts===1)throw Error('injected-init');},dispose(){throw Error('injected-dispose');}});
  T.modules.register('last',{init(){calls.push('last');},dispose(){calls.push('dispose-last');}});
  T.lifecycle.register('modules',{init:T.modules.init,hydrate:T.modules.hydrate,dispose:T.modules.dispose});
  T.lifecycle.start();assert.deepEqual(calls,['first','last']);assert.equal(T.lifecycle.preparing(),false);
  T.lifecycle.start();T.lifecycle.start();assert.equal(attempts,2);assert.equal(calls.length,2,'Successful initializers run once while failed initialization retries');
  T.lifecycle.dispose({});assert.ok(calls.includes('dispose-first')&&calls.includes('dispose-last'),'One failed disposer cannot block unrelated cleanup');
  assert.deepEqual(errors,['injected-init','injected-dispose']);
  const order=[];T.lifecycle.register('high',{hydrateOrder:20,hydrate(){order.push('high');},dispose(){order.push('dispose-high');}});
  T.lifecycle.register('low',{hydrateOrder:-20,hydrate(){order.push('low');},dispose(){order.push('dispose-low');}});
  T.lifecycle.hydrate({});T.lifecycle.dispose({});assert.deepEqual(order,['low','high','dispose-high','dispose-low']);
}
let completed = false;
process.on("beforeExit", () => { if (!completed && !process.exitCode) { console.error("Lifecycle regression did not finish"); process.exitCode = 1; } });
(async()=>{
  lifecycle();faultIsolation();await selectionRaces();await avatarLocks();
  for(const outcome of ['success','error']) {await avatar(outcome);await composer(outcome);await upload(outcome);}
  await avatar('success',true);
  completed = true;
  console.log('PASS single lifecycle ownership and disposed avatar/composer/upload success, failures and FileReader cancellation');
})().catch(error=>{console.error(error);process.exitCode=1;});
