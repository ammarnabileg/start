// مجسّمات الصفحة الرئيسية: حدود الدول العربية مقطّعة إلى مثلثات، ومكعب مستدير الحواف قابل للتمديد.
// مبني على أسلوب «صَقْل» (Pythonation, MIT). لا صور ولا مكتبات خارجية: كل شيء هندسة إجرائية.
// الإدخال: countries.txt (رمز الدولة ثم نقاط الحدود). الإخراج: assets/home-3d-scene.js
#include <cstdio>
#include <cmath>
#include <cstdint>
#include <cstdlib>
#include <string>
#include <vector>
#include <iostream>
#include <sstream>
using namespace std;
struct P { double x, y; };
static string b64(const vector<uint8_t>& d){ static const char* T="ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/"; string o; for(size_t i=0;i<d.size();i+=3){ unsigned v=d[i]<<16|(i+1<d.size()?d[i+1]<<8:0)|(i+2<d.size()?d[i+2]:0); o+=T[v>>18]; o+=T[v>>12&63]; o+=i+1<d.size()?T[v>>6&63]:'='; o+=i+2<d.size()?T[v&63]:'='; } return o; }
static void u16(vector<uint8_t>& d,int v){ if(v<0||v>65535) exit(4); d.push_back(v&255); d.push_back(v>>8); }
static double crs(P a,P b,P c){ return (b.x-a.x)*(c.y-a.y)-(b.y-a.y)*(c.x-a.x); }
static double area(const vector<P>& p){ double s=0; for(size_t i=0;i<p.size();i++){ P a=p[i],b=p[(i+1)%p.size()]; s+=a.x*b.y-b.x*a.y; } return s/2; }
// قص الأذن: يكفي لمضلعات بسيطة من بضع مئات النقاط
static vector<int> ears(const vector<P>& p){ vector<int> id,t; for(size_t i=0;i<p.size();i++) id.push_back(i); size_t guard=0;
  while(id.size()>3 && guard++<200000){ bool cut=false; size_t n=id.size(), best=n; double bq=-1;
    for(size_t i=0;i<n;i++){ int a=id[(i+n-1)%n],b=id[i],c=id[(i+1)%n]; double k=crs(p[a],p[b],p[c]); if(k<=1e-9) continue; bool in=false;
      for(int q:id) if(q!=a&&q!=b&&q!=c&&crs(p[a],p[b],p[q])>=0&&crs(p[b],p[c],p[q])>=0&&crs(p[c],p[a],p[q])>=0){ in=true; break; }
      if(in) continue; double L=hypot(p[a].x-p[c].x,p[a].y-p[c].y)+1e-6, ql=k/(L*L); if(ql>bq){ bq=ql; best=i; } }
    if(best<n){ t.insert(t.end(),{id[(best+n-1)%n],id[best],id[(best+1)%n]}); id.erase(id.begin()+best); cut=true; }
    if(!cut){ size_t w=0; double m=1e18; for(size_t i=0;i<n;i++){ double k=fabs(crs(p[id[(i+n-1)%n]],p[id[i]],p[id[(i+1)%n]])); if(k<m){ m=k; w=i; } } id.erase(id.begin()+w); } }
  if(id.size()==3) t.insert(t.end(),{id[0],id[1],id[2]}); return t; }
int main(){
  string line; int pts=0,tris=0; bool first=true; printf("/* يُبنى من tools/saql/product.cpp. لا تعدّله يدويًّا */\nwindow.HOME3D={\"q\":40,\"polys\":[");
  while(getline(cin,line)){ stringstream s(line); string code; s>>code; vector<P> p; P a; while(s>>a.x>>a.y) if(p.empty()||hypot(a.x-p.back().x,a.y-p.back().y)>.6) p.push_back(a);
    while(p.size()>3&&hypot(p[0].x-p.back().x,p[0].y-p.back().y)<=.6) p.pop_back(); if(p.size()<3) continue;
    if(area(p)<0) p=vector<P>(p.rbegin(),p.rend()); if(area(p)<1.2) continue;
    auto t=ears(p); double sum=0; for(size_t i=0;i<t.size();i+=3) sum+=crs(p[t[i]],p[t[i+1]],p[t[i+2]])/2;
    if(fabs(sum-area(p))>area(p)*.02){ fprintf(stderr,"bad triangulation %s %.1f/%.1f\n",code.c_str(),sum,area(p)); return 5; }
    vector<uint8_t> xy,ix; for(P q:p){ u16(xy,lround(q.x*40)); u16(xy,lround(q.y*40)); } for(int i:t) u16(ix,i); pts+=p.size(); tris+=t.size()/3;
    printf("%s[\"%s\",\"%s\",\"%s\"]",first?"":",",code.c_str(),b64(xy).c_str(),b64(ix).c_str()); first=false; }
  // مكعب مستدير: لكل رأس اتجاه السطح (n) وركنه (c). الموضع النهائي = n*r + c*half فيتمدد بلا تشويه للحواف
  const int K=5; vector<uint8_t> v,ix; int base=0; auto push=[&](double q){ v.push_back(uint8_t(int8_t(lround(q*127)))); };
  for(int f=0;f<6;f++){ int ax=f/2; double sg=f%2?-1:1;
    for(int j=0;j<2*K;j++) for(int i=0;i<2*K;i++){ auto ang=[&](int k,double& c){ c=k<K?-1:1; return (k<K?double(k-(K-1)):double(k-K))/(K-1)*M_PI/4; }; double ca,cb,A=ang(i,ca),B=ang(j,cb); double n[3],c[3]; n[ax]=sg; n[(ax+1)%3]=tan(A); n[(ax+2)%3]=tan(B); double L=sqrt(n[0]*n[0]+n[1]*n[1]+n[2]*n[2]); c[ax]=sg; c[(ax+1)%3]=ca; c[(ax+2)%3]=cb; for(double q:n) push(q/L); for(double q:c) push(q); }
    int w=2*K; for(int j=0;j<w-1;j++) for(int i=0;i<w-1;i++){ int a=base+j*w+i; for(int q:{a,a+1,a+w,a+w,a+1,a+w+1}) u16(ix,q); } base+=w*w; }
  printf("],\"box\":[\"%s\",\"%s\"]};\n",b64(v).c_str(),b64(ix).c_str()); fprintf(stderr,"points %d triangles %d box %d\n",pts,tris,base); }
