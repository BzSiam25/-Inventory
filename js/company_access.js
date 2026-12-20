(() => {
 const inputs = [...document.querySelectorAll('[name="modules[]"]')];
 const counter = document.getElementById('moduleSelectionCount');
 const role = document.getElementById('modal_role');
 const companyAdminDefaults = document.getElementById('companyAdminModuleDefaults');
 const moderatorModules = document.querySelector('[data-moderator-modules]');
 const assets = inputs.find(input => input.value === 'assets');
 const drafts = inputs.find(input => input.value === 'asset_drafts');
 function refresh() {
  const isCompanyAdmin = role?.value === 'admin';
  if (companyAdminDefaults) companyAdminDefaults.hidden = !isCompanyAdmin;
  if (moderatorModules) {
   moderatorModules.hidden = isCompanyAdmin;
   moderatorModules.disabled = isCompanyAdmin;
  }
  const available = inputs.filter(input => !input.matches(':disabled'));
  if (counter) counter.textContent = `${available.filter(input => input.checked).length} of ${available.length} selected`;
 }
 window.setAccountModules = keys => {
  for (const input of inputs) input.checked = keys.includes(input.value);
  refresh();
 };
 role?.addEventListener('change', refresh);
 for (const input of inputs) input.addEventListener('change', () => {
  if (input === drafts && drafts.checked && assets) assets.checked = true;
  if (input === assets && !assets.checked && drafts) drafts.checked = false;
  refresh();
 });
 for (const button of document.querySelectorAll('[data-access-select]')) button.addEventListener('click', () => {
  const select = button.dataset.accessSelect === 'all';
  for (const input of inputs) if (!input.matches(':disabled')) input.checked = select;
  refresh();
 });
 document.getElementById('assignModeratorModal')?.addEventListener('shown.bs.modal',()=>{for(const pane of document.querySelectorAll('#assignModeratorModal .account-panel-scroll'))pane.scrollTop=0;});
 const profile=document.getElementById('employeeAccountProfile'),status=document.getElementById('employeeAccountProfileStatus'),fields=document.getElementById('employeeAccountProfileFields');
 let profileRequest=null;
 profile?.addEventListener('hidden.bs.modal',()=>{profileRequest?.abort();});
 document.addEventListener('click',async event=>{
  const trigger=event.target.closest('[data-employee-profile]');if(!trigger)return;
  profileRequest?.abort();const request=new AbortController();profileRequest=request;
  fields.replaceChildren();status.textContent='Loading employee information...';bootstrap.Modal.getOrCreateInstance(profile).show();
  try{const response=await fetch('company_admins_logs.php?action=employee_profile&emp_id='+encodeURIComponent(trigger.dataset.employeeProfile),{credentials:'same-origin',cache:'no-store',signal:request.signal});const result=await response.json();if(profileRequest!==request)return;if(!response.ok||!result.success)throw Error(result.message||'Employee information could not be loaded.');
   const labels={name:'Full name',emp_id:'Employee ID',designation:'Designation',department:'Department',section:'Section',company:'Company',email:'Email',date_of_joining:'Joining date'};
   for(const [key,label] of Object.entries(labels)){const pair=document.createElement('div'),term=document.createElement('dt'),value=document.createElement('dd');term.textContent=label;value.textContent=result.employee[key]||'Not recorded';pair.append(term,value);fields.append(pair);}status.textContent='';
  }catch(error){if(error.name!=='AbortError'&&profileRequest===request)status.textContent=error.message;}
 });
 refresh();
})();
