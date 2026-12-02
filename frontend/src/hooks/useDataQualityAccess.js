import { useState, useEffect } from 'react';
import { getDataQualityAccess } from '../services/api';

// The backend decides who may use Data Quality (DATA_QUALITY_USERS). The answer is asked
// once per login token and shared by the sidebar and the route.
let cachedToken = null;
let cachedRequest = null;

const askAccess = () => {
  const token = localStorage.getItem('token');
  if (!token) return Promise.resolve(false);
  if (token !== cachedToken || !cachedRequest) {
    cachedToken = token;
    cachedRequest = getDataQualityAccess()
      .then((res) => Boolean(res?.allowed))
      .catch(() => {
        cachedRequest = null;
        return false;
      });
  }
  return cachedRequest;
};

/** null while asking, then true or false. */
const useDataQualityAccess = () => {
  const [allowed, setAllowed] = useState(null);

  useEffect(() => {
    let active = true;
    askAccess().then((value) => {
      if (active) setAllowed(value);
    });
    return () => {
      active = false;
    };
  }, []);

  return allowed;
};

export default useDataQualityAccess;
