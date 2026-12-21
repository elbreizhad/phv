import numpy as np, wave, os
sr=44100; D=float(os.environ.get("D","119")); n=int(sr*D); t=np.arange(n)/sr
def f(m): return 440*2**((m-69)/12)
# Fmaj7 - Am7 - Dm9 - Bbmaj7 (Fa majeur, doux)
chords=[[53,60,64,69],[57,60,64,67],[50,57,62,65],[46,57,62,65]]
bass=[41,45,38,46]
L=4.0; out=np.zeros(n)
env_pad=lambda x: np.clip(x/1.2,0,1)*np.clip((L+1.2-x)/1.2,0,1)
k=0; s=0.0
while s<D:
    c=chords[k%4]; i0=int(s*sr); i1=min(n,int((s+L+1.2)*sr)); tt=t[i0:i1]-s
    e=env_pad(tt)
    for m in c:
        for det in (-0.12,0.12):
            fr=f(m+det/1)
            out[i0:i1]+=0.035*e*(np.sin(2*np.pi*fr*tt)+0.25*np.sin(4*np.pi*fr*tt))
    out[i0:i1]+=0.06*e*np.sin(2*np.pi*f(bass[k%4]-12+12)*tt)
    # arpège léger
    arp=c+[c[1]+12]
    for j,m in enumerate(arp*2):
        st=j*0.5
        a0=int((s+st)*sr); a1=min(n,a0+int(1.6*sr))
        if a0>=n: break
        ta=t[a0:a1]-(s+st)
        out[a0:a1]+=0.03*np.exp(-ta*3.2)*np.sin(2*np.pi*f(m+12)*ta)*np.clip(ta/0.01,0,1)
    s+=L; k+=1
# fondu
out*=np.clip(t/2.5,0,1)*np.clip((D-t)/4.0,0,1)
# écho doux
d=int(0.28*sr); y=out.copy(); y[d:]+=0.35*out[:-d]; y[2*d:]+=0.15*out[:-2*d]
y/=np.max(np.abs(y))*1.12
st=np.stack([y,np.roll(y,int(0.012*sr))],1)
w=wave.open('musique.wav','wb');w.setnchannels(2);w.setsampwidth(2);w.setframerate(sr)
w.writeframes((st*32767*0.55).astype(np.int16).tobytes());w.close()
