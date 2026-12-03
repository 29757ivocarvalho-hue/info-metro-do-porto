// Mostra, em tempo real, quanto falta para o serviço de hoje começar ou acabar.
const hoje=document.getElementById('hoje');
if(hoje){
  const ini=new Date(hoje.dataset.ini), fim=new Date(hoje.dataset.fim), saida=document.getElementById('hoje-estado');
  const fmt=ms=>{const m=Math.floor(ms/60000);return Math.floor(m/60)+' h '+String(m%60).padStart(2,'0')+' min';};
  const atualizar=()=>{const agora=new Date();
    saida.textContent = agora<ini ? 'Começa dentro de '+fmt(ini-agora)
                      : agora<fim ? 'Em serviço — termina dentro de '+fmt(fim-agora)
                      : 'Serviço de hoje terminado';};
  atualizar(); setInterval(atualizar,30000);
}
